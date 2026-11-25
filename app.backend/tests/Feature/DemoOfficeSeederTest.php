<?php

use App\Enums\VoucherCodeFormat;
use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\OutboxMessage;
use App\Models\Package;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\SmsLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherPin;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\Sms\LogSmsService;
use App\Services\Sms\OutboxService;
use App\Services\VoucherPinService;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
use Database\Seeders\DemoOfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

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

it('shows the PIN on the SMS log only where the office switch is on, with the log driver', function () {
    config(['sms.gateway' => 'log', 'sms.enabled' => true]);
    demoSeed();
    $office = Tenant::query()->where('code', 'demo')->firstOrFail();

    Tenancy::runAs($office->id, function () {
        $voucher = Voucher::query()->where('voucher_code', 'DEMO01-0003/1')->firstOrFail();
        $voucher->farmer->update(['phone' => '0888123456']);

        app(VoucherPinService::class)->issue($voucher->fresh(), null, 'reissued');
        $message = OutboxMessage::query()->where('template_code', 'VOUCHER_PIN')
            ->where('recipient', 'like', '%888123456')->latest()->firstOrFail();
        app(OutboxService::class)->deliver($message, 5);

        $logged = SmsLog::query()->where('template_code', 'VOUCHER_PIN')->latest('created_at')->firstOrFail()->message;
        expect($logged)->not->toContain('••••••')
            ->and($logged)->toMatch('/\d{6}/');

        expect(Package::query()->where('name', DemoOfficeSeeder::DEMO_PACKAGE)->firstOrFail()->items()->pluck('input_name')->all())
            ->toEqualCanonicalizing(['NPK 23-21-0+4S', 'Urea', 'Hybrid Maize Seed']);
    });

    // IFAD never turned it on: masked.
    expect(app(SettingsService::class)->showPinsInLog())->toBeFalse();
});

it('lets only a holder of notifications.show_pins change the switch', function () {
    $officer = User::factory()->create();
    $officer->assignRole('officer');

    actingAs($officer)->getJson('/api/v1/sms-logs/pin-display')
        ->assertOk()->assertJsonPath('data.show_pins', false);
    actingAs($officer)->putJson('/api/v1/sms-logs/pin-display', ['show_pins' => true])->assertForbidden();

    $admin = User::query()->where('email', 'boss@example.test')->firstOrFail();
    actingAs($admin)->putJson('/api/v1/sms-logs/pin-display', ['show_pins' => true])
        ->assertOk()->assertJsonPath('data.show_pins', true);
    expect(app(SettingsService::class)->showPinsInLog())->toBeTrue();
});

it('keeps PINs masked on the log when the switch is off', function () {
    config(['sms.gateway' => 'log', 'sms.enabled' => true]);
    $gateway = app(LogSmsService::class);
    $gateway->sendSms('0888123456', 'Your PIN is 482913', 'VOUCHER_PIN', ['secrets' => ['482913']]);

    expect(SmsLog::query()->latest('created_at')->firstOrFail()->message)->toBe('Your PIN is ••••••');
});
