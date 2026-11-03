<?php

use App\Enums\VoucherCodeFormat;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\VoucherNumberService;
use App\Services\VoucherSheetService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

/**
 * The PROVIDED format (2026-11-03): stop generating numbers and use the
 * serial on PMU's list. Two members share a serial; each has their own
 * package, so their own voucher, and both carry the one printed number.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    app(SettingsService::class)->flush();
});

function psProvided(): void
{
    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::PROVIDED);
    app(SettingsService::class)->flush();
}

function psGroup(): Group
{
    return Group::query()->where('name', 'Bvumo')->first()
        ?? (new GroupService)->create(array_merge(testLocation(), ['name' => 'Bvumo', 'type' => 'CLUB', 'max_members' => 200]));
}

function psFarmer(string $name): Farmer
{
    return (new FarmerService)->create([
        'group_id' => psGroup()->id,
        'full_name' => $name,
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 1,
        'validation_status' => 'VALIDATED',
    ]);
}

function psLine(string $name, ?string $serial, ?Farmer $farmer = null): RosterEntry
{
    static $row = 2;

    $line = RosterEntry::create([
        'source_file' => 'Final Balaka Data for upload.xlsx',
        'source_sheet' => 'Balaka',
        'source_row' => $row++,
        'source_fo_code' => 'BLK001',
        'source_fo_name' => 'Bvumo',
        'source_serial' => $serial,
        'source_name' => $name,
        'search_name' => RosterNormaliser::name($name),
        'gender' => 'F',
    ]);

    if ($farmer !== null) {
        $line->farmer_id = $farmer->getKey();
        $line->save();
    }

    return $line;
}

function psVoucher(Farmer $farmer, string $code): Voucher
{
    $package = Package::query()->first() ?? (new PackageService)->create([
        'season_id' => Season::query()->value('id'),
        'name' => 'Fertilizer Pack',
        'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    return Voucher::create([
        'voucher_code' => $code,
        'voucher_number' => VoucherCodeFormat::numberFor($code),
        'season_id' => $package->season_id,
        'package_id' => $package->id,
        'package_type' => $package->type,
        'covers_fertilizer' => true,
        'covers_seeds' => false,
        'covers_pesticides' => false,
        'farmer_id' => $farmer->getKey(),
        'group_id' => $farmer->group_id,
        'status' => 'ISSUED',
        'issued_at' => now(),
        'voucher_code_format' => VoucherCodeFormat::PROVIDED,
    ]);
}

it('uses the serial as given, one number for the pair, one code each', function () {
    psProvided();
    $a = psLine('Jane Banda', 'BLK001-0001');
    $b = psLine('John Banda', 'BLK001-0001');
    $c = psLine('Mary Phiri', 'BLK001-0002');

    $result = app(VoucherNumberService::class)->generateForFo('BLK001', dryRun: false);

    expect($result['numbered'])->toBe(3)
        ->and($a->fresh()->voucher_code)->toBe('BLK001-0001/1')
        ->and($b->fresh()->voucher_code)->toBe('BLK001-0001/2')
        ->and($a->fresh()->voucher_number)->toBe('BLK001-0001')
        ->and($b->fresh()->voucher_number)->toBe('BLK001-0001')
        ->and($c->fresh()->voucher_code)->toBe('BLK001-0002/1')
        ->and($a->fresh()->voucher_code_format)->toBe(VoucherCodeFormat::PROVIDED);
});

it('writes nothing on a dry run but counts the same', function () {
    psProvided();
    psLine('Jane Banda', 'BLK001-0001');
    psLine('John Banda', 'BLK001-0001');

    $result = app(VoucherNumberService::class)->generateForFo('BLK001', dryRun: true);

    expect($result['numbered'])->toBe(2)
        ->and(RosterEntry::query()->whereNotNull('voucher_code')->count())->toBe(0);
});

it('invents nothing for a line with no serial', function () {
    psProvided();
    $line = psLine('No Serial', null);

    $result = app(VoucherNumberService::class)->generateForFo('BLK001', dryRun: false);

    expect($result['numbered'])->toBe(0)
        ->and($result['problems'][0])->toContain('no serial')
        ->and($line->fresh()->voucher_code)->toBeNull();
});

it('gives each member their own code off their own line', function () {
    $jane = psFarmer('Jane Banda');
    $john = psFarmer('John Banda');
    psLine('Jane Banda', 'BLK001-0001', $jane);
    psLine('John Banda', 'BLK001-0001', $john);
    psProvided();
    app(VoucherNumberService::class)->generateForFo('BLK001', dryRun: false);

    $forJane = app(VoucherNumberService::class)->forAllocation($jane);
    $forJohn = app(VoucherNumberService::class)->forAllocation($john);

    expect($forJane['code'])->toBe('BLK001-0001/1')
        ->and($forJohn['code'])->toBe('BLK001-0001/2')
        ->and($forJane['format'])->toBe(VoucherCodeFormat::PROVIDED)
        ->and(VoucherCodeFormat::numberFor($forJohn['code']))->toBe('BLK001-0001');
});

it('asks the counter which member is collecting when the number is shared', function () {
    psVoucher(psFarmer('Jane Banda'), 'BLK001-0001/1');
    psVoucher(psFarmer('John Banda'), 'BLK001-0001/2');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $response = actingAs($admin)->getJson('/api/v1/vouchers/lookup?code=blk001-0001')->assertStatus(300);

    expect($response->json('members'))->toHaveCount(2)
        ->and($response->json('members.0.voucher_code'))->toBe('BLK001-0001/1')
        ->and($response->json('members.1.full_name'))->toBe('John Banda');

    actingAs($admin)->getJson('/api/v1/vouchers/lookup?code=BLK001-0001/2')
        ->assertOk()
        ->assertJsonPath('data.voucher_code', 'BLK001-0001/2');
});

it('finds a number held by one member alone without asking', function () {
    psVoucher(psFarmer('Mary Phiri'), 'BLK001-0002/1');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    actingAs($admin)->getJson('/api/v1/vouchers/lookup?code=BLK001-0002')
        ->assertOk()
        ->assertJsonPath('data.voucher_code', 'BLK001-0002/1');
});

it('never hands a shared number to somebody else as a code', function () {
    psVoucher(psFarmer('Jane Banda'), 'BLK001-0001/1');

    expect(app(VoucherNumberService::class)->isCodeFree('BLK001-0001'))->toBeFalse();
});

it('prints the shared number on the sheet for both members', function () {
    psProvided();
    psLine('Jane Banda', 'BLK001-0001');
    psLine('John Banda', 'BLK001-0001');
    app(VoucherNumberService::class)->generateForFo('BLK001', dryRun: false);

    $sheet = app(VoucherSheetService::class)->compose('BLK001');

    expect(array_column($sheet['rows'], 'voucher_number'))->toBe(['BLK001-0001', 'BLK001-0001'])
        ->and($sheet['first_code'])->toBe('BLK001-0001');
});

it('offers the provided format on the console, marked as needing a second factor', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $formats = collect(actingAs($admin)->getJson('/api/v1/voucher-numbering')->assertOk()->json('meta.formats'))
        ->keyBy('value');

    expect($formats['PROVIDED']['can_pre_generate'])->toBeTrue()
        ->and($formats['PROVIDED']['guessable'])->toBeTrue();
});
