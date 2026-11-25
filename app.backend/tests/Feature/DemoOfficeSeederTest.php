<?php

use App\Enums\VoucherCodeFormat;
use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherPin;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\VoucherPinService;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
use Database\Seeders\DemoOfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

/**
 * The demo office (2026-11-25): IFAD's shape, none of IFAD's people.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    testLocation();

    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    (new PackageService)->create([
        'season_id' => $season->id, 'name' => 'Maize Starter Combo', 'type' => 'COMBO',
        'covers' => ['FERTILIZER', 'SEEDS'], 'is_active' => true,
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    $admin = User::factory()->create(['email' => 'boss@example.test']);
    $admin->assignRole('admin');
});

function demoSeed(): DemoOfficeSeeder
{
    $seeder = new DemoOfficeSeeder;
    $seeder->run();

    return $seeder;
}

it('builds a demo office shaped like IFAD and leaves IFAD alone', function () {
    $ifadFarmers = Farmer::query()->count();

    $seeder = demoSeed();
    $office = Tenant::query()->where('code', 'demo')->firstOrFail();

    expect(Farmer::query()->count())->toBe($ifadFarmers);

    Tenancy::runAs($office->id, function () use ($seeder) {
        expect(Farmer::query()->count())->toBe(5)
            ->and(RosterEntry::query()->count())->toBe(7)
            ->and(RosterEntry::query()->whereNull('farmer_id')->count())->toBe(2)
            ->and(AgroDealer::query()->where('accreditation_status', 'ACCREDITED')->count())->toBe(1)
            ->and(app(SettingsService::class)->voucherCodeFormat())->toBe(VoucherCodeFormat::PROVIDED)
            ->and(app(SettingsService::class)->pairsTogether())->toBeTrue()
            ->and(app(SettingsService::class)->pinRequired())->toBeTrue();

        $codes = Voucher::query()->orderBy('voucher_code')->pluck('voucher_code')->all();
        expect($codes)->toBe(['DEMO01-0001/1', 'DEMO01-0001/2', 'DEMO01-0002/1', 'DEMO01-0002/2', 'DEMO01-0003/1'])
            ->and(array_keys($seeder->pins))->toEqualCanonicalizing($codes);

        // The printed PIN is the one the counter accepts.
        $voucher = Voucher::query()->where('voucher_code', 'DEMO01-0001/1')->firstOrFail();
        app(VoucherPinService::class)->verify($voucher, $seeder->pins['DEMO01-0001/1']);
    });

    // Every IFAD admin can open the demo office.
    $boss = User::query()->where('email', 'boss@example.test')->firstOrFail();
    expect($boss->tenants()->pluck('code')->all())->toContain('demo');
});

it('can be run again without making anything twice, with fresh PINs', function () {
    $first = demoSeed();
    $second = demoSeed();

    $office = Tenant::query()->where('code', 'demo')->firstOrFail();
    Tenancy::runAs($office->id, function () use ($second) {
        expect(Voucher::query()->count())->toBe(5)
            ->and(Farmer::query()->count())->toBe(5)
            ->and(VoucherPin::query()->count())->toBe(5);

        $voucher = Voucher::query()->where('voucher_code', 'DEMO01-0002/2')->firstOrFail();
        app(VoucherPinService::class)->verify($voucher, $second->pins['DEMO01-0002/2']);
    });
    expect($first->pins)->toHaveCount(5);
});
