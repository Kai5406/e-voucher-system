<?php

use App\Enums\VoucherCodeFormat;
use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Shared voucher numbers are served together (PMU, November 2026): both
 * members of a pair are checked, PIN and identity, before either is served.
 */
beforeEach(function () {
    Queue::fake();
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::PROVIDED);
    app(SettingsService::class)->flush();
});

function ppGroup(): Group
{
    return Group::query()->where('name', 'Bvumo')->first()
        ?? (new GroupService)->create(array_merge(testLocation(), ['name' => 'Bvumo', 'type' => 'CLUB']));
}

function ppFarmer(string $name): Farmer
{
    return (new FarmerService)->create([
        'group_id' => ppGroup()->id,
        'full_name' => $name,
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 1,
        'validation_status' => 'VALIDATED',
    ]);
}

function ppVoucher(Farmer $farmer, string $code): Voucher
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

function ppDealer(): User
{
    $user = User::factory()->dealer()->create();
    $user->assignRole('dealer');
    AgroDealer::create([
        'shop_code' => 'AD-PP'.substr(uniqid(), -4),
        'shop_name' => 'Pair Shop',
        'owner_name' => 'Owner',
        'district_id' => testDistrict()->id,
        'epa_id' => testEpa()->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
        'user_id' => $user->id,
    ]);

    return $user;
}

/** @return array{a: Voucher, b: Voucher, dealer: User} */
function ppPair(): array
{
    return [
        'a' => ppVoucher(ppFarmer('Jane Banda'), 'BLK001-0001/1'),
        'b' => ppVoucher(ppFarmer('John Phiri'), 'BLK001-0001/2'),
        'dealer' => ppDealer(),
    ];
}

function ppMember(Voucher $v): array
{
    return ['voucher_id' => $v->getKey(), 'verification_method' => 'NATIONAL_ID'];
}

function ppRedeem(User $dealer, Voucher $voucher, ?string $pass, string $ref): TestResponse
{
    return actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions', array_filter([
        'voucher_id' => $voucher->getKey(),
        'verification_method' => 'NATIONAL_ID',
        'client_reference' => $ref,
        'pair_pass_id' => $pass,
        'channel' => 'APP',
        'gps_lat' => -14.98,
        'gps_lng' => 34.95,
    ]));
}

it('refuses to serve one member of a pair while the partner was not checked', function () {
    ['a' => $a, 'dealer' => $dealer] = ppPair();

    ppRedeem($dealer, $a, null, 'r-1')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('pair_pass_id');

    expect($a->fresh()->status)->toBe('ISSUED');
});

it('serves both members once both were checked together', function () {
    ['a' => $a, 'b' => $b, 'dealer' => $dealer] = ppPair();

    $pass = actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions/pair-check', [
        'voucher_number' => 'blk001-0001',
        'members' => [ppMember($a), ppMember($b)],
    ])->assertCreated()->json('data.pair_pass_id');

    ppRedeem($dealer, $a, $pass, 'r-a')->assertCreated();
    ppRedeem($dealer, $b, $pass, 'r-b')->assertCreated();

    expect($a->fresh()->status)->toBe('REDEEMED')
        ->and($b->fresh()->status)->toBe('REDEEMED');
});

it('will not issue a pass with only one member checked', function () {
    ['a' => $a, 'dealer' => $dealer] = ppPair();

    actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions/pair-check', [
        'voucher_number' => 'BLK001-0001',
        'members' => [ppMember($a), ppMember($a)],
    ])->assertUnprocessable()->assertJsonValidationErrors('members');
});

it('a pass issued to one counter user is no good to another', function () {
    ['a' => $a, 'b' => $b, 'dealer' => $dealer] = ppPair();
    $pass = actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions/pair-check', [
        'voucher_number' => 'BLK001-0001',
        'members' => [ppMember($a), ppMember($b)],
    ])->json('data.pair_pass_id');

    ppRedeem(ppDealer(), $a, $pass, 'r-x')->assertUnprocessable()->assertJsonValidationErrors('pair_pass_id');
});

it('a pass runs out', function () {
    ['a' => $a, 'b' => $b, 'dealer' => $dealer] = ppPair();
    $pass = actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions/pair-check', [
        'voucher_number' => 'BLK001-0001',
        'members' => [ppMember($a), ppMember($b)],
    ])->json('data.pair_pass_id');

    $this->travel(16)->minutes();

    ppRedeem($dealer, $a, $pass, 'r-late')->assertUnprocessable()->assertJsonValidationErrors('pair_pass_id');
});

it('a wrong PIN for either member stops the pair, and says whose', function () {
    ['a' => $a, 'b' => $b, 'dealer' => $dealer] = ppPair();
    app(SettingsService::class)->setPinRequired(true);
    app(SettingsService::class)->flush();

    $response = actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions/pair-check', [
        'voucher_number' => 'BLK001-0001',
        'members' => [ppMember($a) + ['pin' => '123456'], ppMember($b) + ['pin' => '123456']],
    ])->assertUnprocessable();

    expect($response->json('errors.members.0'))->toStartWith('Jane Banda:');
});

it('lets the office turn pairs-together off, and then each is served alone', function () {
    ['a' => $a, 'dealer' => $dealer] = ppPair();
    app(SettingsService::class)->setPairsTogether(false);
    app(SettingsService::class)->flush();

    ppRedeem($dealer, $a, null, 'r-alone')->assertCreated();
});

it('serves the last member alone once the partner has collected everything', function () {
    ['a' => $a, 'b' => $b, 'dealer' => $dealer] = ppPair();
    app(SettingsService::class)->setPairsTogether(false);
    app(SettingsService::class)->flush();
    ppRedeem($dealer, $a, null, 'r-first')->assertCreated();

    app(SettingsService::class)->setPairsTogether(true);
    app(SettingsService::class)->flush();
    ppRedeem($dealer, $b, null, 'r-second')->assertCreated();
});

it('tells the app the office rules', function () {
    ['dealer' => $dealer] = ppPair();

    $rules = actingAs($dealer, 'sanctum')->getJson('/api/v1/dealer/dashboard')
        ->assertOk()->json('data.rules');

    expect($rules)->toBe([
        'verification_policy' => 'SECOND_FACTOR',
        'pin_required' => false,
        'pairs_together' => true,
        'shared_numbers' => true,
    ]);
});
