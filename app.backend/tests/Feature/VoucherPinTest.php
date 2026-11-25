<?php

use App\Models\AgroDealer;
use App\Models\AuditEvent;
use App\Models\OutboxMessage;
use App\Models\Role;
use App\Models\Season;
use App\Models\SmsLog;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherPin;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\Sms\OutboxService;
use App\Services\VoucherPinService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Database\Seeders\MessageTemplatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

/**
 * Each member's secret PIN (2026-11-03). Only a hash is kept; the SMS is the
 * one place it exists in clear, and even the outbox and the log hide it.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    $this->seed(MessageTemplatesSeeder::class);
    app(SettingsService::class)->flush();
});

/**
 * @return array{voucher: Voucher, dealerUser: User}
 */
function pinCtx(): array
{
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => 'Starter Pack',
        'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    $group = (new GroupService)->create([
        'name' => 'Bvumo',
        'type' => 'CLUB',
        'district_id' => testDistrict()->id,
        'epa_id' => testEpa()->id,
    ]);
    clearForAllocation($group);

    $farmer = (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Jane Banda',
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 34,
        'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]);

    $voucher = app(VoucherService::class)->allocate(['farmer_id' => $farmer->id, 'package_id' => $package->id]);

    $dealerUser = User::factory()->dealer()->create();
    $dealerUser->assignRole('dealer');
    AgroDealer::create([
        'shop_code' => 'AD-PIN'.substr(uniqid(), -3),
        'shop_name' => 'Test Shop',
        'owner_name' => 'Owner',
        'district_id' => testDistrict()->id,
        'epa_id' => testEpa()->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
        'user_id' => $dealerUser->id,
    ]);

    return compact('voucher', 'dealerUser');
}

/** The PIN, read back out of the outbox the way only the sender can. */
function pinFromOutbox(Voucher $voucher): string
{
    $sealed = OutboxMessage::query()
        ->where('template_code', 'VOUCHER_PIN')
        ->where('correlation_id', $voucher->id)
        ->latest('created_at')
        ->firstOrFail()
        ->variables['pin'];

    return Crypt::decryptString(substr($sealed, strlen('sealed:')));
}

function pinWrong(string $pin): string
{
    return $pin === '135792' ? '246813' : '135792';
}

function pinRedeem(User $dealer, Voucher $voucher, ?string $pin): TestResponse
{
    return actingAs($dealer, 'sanctum')->postJson('/api/v1/redemptions', array_filter([
        'voucher_id' => $voucher->id,
        'verification_method' => 'NATIONAL_ID',
        'pin' => $pin,
    ]));
}

it('gives every member a PIN at allocation, and keeps only its hash', function () {
    ['voucher' => $voucher] = pinCtx();

    $pin = pinFromOutbox($voucher);
    $record = VoucherPin::query()->where('voucher_id', $voucher->id)->sole();

    expect($pin)->toMatch('/^\d{6}$/')
        ->and(Hash::check($pin, $record->pin_hash))->toBeTrue()
        ->and($record->toArray())->not->toHaveKey('pin_hash');
});

it('never stores the PIN in clear, in the outbox or the SMS log', function () {
    ['voucher' => $voucher] = pinCtx();
    $pin = pinFromOutbox($voucher);
    $message = OutboxMessage::query()->where('template_code', 'VOUCHER_PIN')->sole();

    expect($message->variables['pin'])->not->toContain($pin);

    app(OutboxService::class)->deliver($message, 5);

    expect($message->fresh()->variables['pin'])->toBe('[sent]');

    $log = SmsLog::query()->where('template_code', 'VOUCHER_PIN')->sole();
    expect($log->message)->not->toContain($pin)
        ->and($log->message)->toContain('••••••');
});

it('accepts the right PIN at the counter and records it', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealer] = pinCtx();

    pinRedeem($dealer, $voucher, pinFromOutbox($voucher))->assertCreated();

    expect($voucher->redemptions()->first()->pin_verified)->toBeTrue();
});

it('locks the voucher for the day after three wrong PINs, and the log survives', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealer] = pinCtx();
    $pin = pinFromOutbox($voucher);

    pinRedeem($dealer, $voucher, pinWrong($pin))->assertUnprocessable()->assertJsonPath('errors.pin.0', 'Wrong PIN. 2 tries left today.');
    pinRedeem($dealer, $voucher, pinWrong($pin))->assertUnprocessable();
    pinRedeem($dealer, $voucher, pinWrong($pin))->assertUnprocessable()->assertJsonPath('errors.pin.0', 'Wrong PIN. That was the last try: this voucher is locked until midnight.');

    // Even the right one is refused today.
    pinRedeem($dealer, $voucher, $pin)->assertUnprocessable();

    expect($voucher->fresh()->status)->toBe('ISSUED')
        ->and(AuditEvent::query()->where('action', 'voucher.pin_failed')->count())->toBe(2)
        ->and(AuditEvent::query()->where('action', 'voucher.pin_locked')->count())->toBe(1);

    // Tomorrow it opens again.
    $this->travelTo(now()->addDay()->addHour());
    pinRedeem($dealer, $voucher, $pin)->assertCreated();
});

it('tells the counter when to ask for a PIN, never the PIN itself', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealer] = pinCtx();

    $lookup = fn () => actingAs($dealer, 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code='.$voucher->voucher_code)
        ->assertOk()->json('data.pin');

    expect($lookup())->toBe(['required' => false, 'issued' => true, 'locked' => false]);

    app(SettingsService::class)->setPinRequired(true);
    app(SettingsService::class)->flush();
    $pin = pinFromOutbox($voucher);
    foreach (range(1, 3) as $ignored) {
        pinRedeem($dealer, $voucher, pinWrong($pin));
    }

    expect($lookup())->toBe(['required' => true, 'issued' => true, 'locked' => true]);
});

it('does not ask for a PIN while the switch is off', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealer] = pinCtx();

    pinRedeem($dealer, $voucher, null)->assertCreated();
});

it('refuses a hand-over with no PIN when the PIN is required', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealer] = pinCtx();
    app(SettingsService::class)->setPinRequired(true);
    app(SettingsService::class)->flush();

    pinRedeem($dealer, $voucher, null)->assertUnprocessable()->assertJsonValidationErrors('pin');
});

it('lets an officer send a new PIN, which replaces the old one and clears the lock', function () {
    ['voucher' => $voucher] = pinCtx();
    $old = pinFromOutbox($voucher);
    VoucherPin::query()->update(['failed_attempts' => 3, 'locked_until' => now()->addHours(5)]);
    // So the outbox holds only the new PIN's message.
    OutboxMessage::query()->where('template_code', 'VOUCHER_PIN')->delete();

    $officer = User::factory()->create();
    $officer->assignRole('officer');
    actingAs($officer)->postJson("/api/v1/vouchers/{$voucher->id}/pin")->assertOk();

    $new = pinFromOutbox($voucher);
    $record = VoucherPin::query()->sole();

    expect(Hash::check($new, $record->pin_hash))->toBeTrue()
        ->and($new === $old || ! Hash::check($old, $record->pin_hash))->toBeTrue()
        ->and($record->locked_until)->toBeNull()
        ->and($record->reason)->toBe('reset');
});

it('does not let a dealer send a PIN', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealer] = pinCtx();

    actingAs($dealer, 'sanctum')->postJson("/api/v1/vouchers/{$voucher->id}/pin")->assertForbidden();
});

it('will not resend a PIN from the outbox', function () {
    pinCtx();
    $message = OutboxMessage::query()->where('template_code', 'VOUCHER_PIN')->sole();

    expect(fn () => app(OutboxService::class)->requeue($message))->toThrow(ValidationException::class);
});

it('never draws an obvious PIN', function () {
    foreach (['000000', '111111', '123456', '654321', '345678'] as $pin) {
        expect(VoucherPinService::isObvious($pin))->toBeTrue();
    }
    expect(VoucherPinService::isObvious('582614'))->toBeFalse();
});

it('sends PINs in bulk only when told to commit', function () {
    ['voucher' => $voucher] = pinCtx();
    VoucherPin::query()->delete();

    $this->artisan('vouchers:issue-pins')->expectsOutputToContain('Dry run: 1')->assertSuccessful();
    expect(VoucherPin::query()->count())->toBe(0);

    $this->artisan('vouchers:issue-pins --commit')->assertSuccessful();
    expect(VoucherPin::query()->where('voucher_id', $voucher->id)->exists())->toBeTrue();
});

it('sends the name, the shared number and the PIN, under SAPP II, in one SMS', function () {
    ['voucher' => $voucher] = pinCtx();
    $pin = pinFromOutbox($voucher);
    $message = OutboxMessage::query()->where('template_code', 'VOUCHER_PIN')->sole();

    app(OutboxService::class)->deliver($message, 5);

    // The log keeps it masked; the length is what the phone receives.
    $logged = SmsLog::query()->where('template_code', 'VOUCHER_PIN')->sole()->message;

    expect($logged)->toStartWith('SAPP II: Dear Jane,')
        ->and($logged)->toContain($voucher->voucher_number ?? $voucher->voucher_code)
        ->and(mb_strlen($logged))->toBeLessThanOrEqual(160)
        ->and(strlen($pin))->toBe(6);
});
