<?php

use App\Enums\OutboxMessageStatus;
use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\OutboxMessage;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\RedemptionService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

/**
 * Season + package + group + validated farmer + accredited dealer.
 *
 * @return array{farmer: Farmer, package: Package, dealer: AgroDealer}
 */
function notificationCtx(string $phone = '0888123456'): array
{
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => 'Starter Pack',
        'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
    ]));
    clearForAllocation($group);

    $farmer = (new FarmerService)->create(array_merge(testFarmerLocation(), [
        'group_id' => $group->id,
        'full_name' => 'John Phiri',
        'national_id' => 'NID-'.uniqid(),
        'phone' => $phone,
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]));

    $dealer = AgroDealer::create(array_merge(testLocation(), [
        'shop_code' => 'AD-001',
        'shop_name' => 'Kanengo Agro Supplies',
        'owner_name' => 'Grace Mhone',
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]));

    return ['farmer' => $farmer, 'package' => $package, 'dealer' => $dealer];
}

it('alerts the beneficiary when a voucher is issued', function () {
    Queue::fake();
    $ctx = notificationCtx();

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    $queued = OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole();
    expect($queued->template_code)->toBe('VOUCHER_ISSUED')
        ->and($queued->recipient)->toBe('+265888123456')
        ->and($queued->state)->toBe(OutboxMessageStatus::PENDING)
        ->and($queued->variables['voucher_code'])->toBe($voucher->voucher_code)
        ->and($queued->correlation_id)->toBe($voucher->id);
});

it('alerts the beneficiary when a voucher is redeemed, naming the shop', function () {
    Queue::fake();
    $ctx = notificationCtx();

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    app(RedemptionService::class)->redeem([
        'voucher_id' => $voucher->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
    ]);

    // The shop name is the whole point: "a transaction occurred" gives a farmer
    // nothing to dispute, "redeemed at Kanengo Agro Supplies" does.
    $queued = OutboxMessage::where('template_code', 'VOUCHER_REDEEMED')->sole();
    expect($queued->variables['dealer_name'])->toBe('Kanengo Agro Supplies')
        ->and($queued->variables['voucher_code'])->toBe($voucher->voucher_code);
});

it('alerts the beneficiary when a voucher is cancelled', function () {
    Queue::fake();
    $ctx = notificationCtx();

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    app(VoucherService::class)->cancel($voucher);

    expect(OutboxMessage::where('template_code', 'VOUCHER_CANCELLED')->exists())->toBeTrue();
});

it('does not alert when a caller rolls the allocation back', function () {
    Queue::fake();
    $ctx = notificationCtx();

    // A caller wrapping the allocation in its own transaction and then failing.
    // Telling a farmer about a voucher that no longer exists is worse than
    // silence — they would go to a shop and be turned away.
    try {
        DB::transaction(function () use ($ctx) {
            app(VoucherService::class)->allocate([
                'farmer_id' => $ctx['farmer']->id,
                'package_id' => $ctx['package']->id,
            ]);

            throw new RuntimeException('simulated downstream failure');
        });
    } catch (RuntimeException) {
        // expected
    }

    // The outbox row is written in the caller's transaction, so it rolls back
    // with the voucher — a stronger guarantee than a queue push could give.
    expect(OutboxMessage::count())->toBe(0);
});

it('does alert once the allocation commits', function () {
    // The positive control for the test above — proving the assertion there
    // fails for the right reason rather than because nothing ever queues.
    Queue::fake();
    $ctx = notificationCtx();

    DB::transaction(function () use ($ctx) {
        app(VoucherService::class)->allocate([
            'farmer_id' => $ctx['farmer']->id,
            'package_id' => $ctx['package']->id,
        ]);
    });

    // The voucher message, plus the member's PIN in its own SMS.
    expect(OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->count())->toBe(1);
});

it('issues the voucher even when the farmer has an unusable phone number', function () {
    Queue::fake();
    $ctx = notificationCtx(phone: '123');

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    // Bad phone data is endemic in FISP registers — it must never block the
    // allocation itself.
    expect($voucher->status)->toBe('ISSUED');
});

it('records an unreachable beneficiary instead of silently skipping them', function () {
    Queue::fake();
    $ctx = notificationCtx(phone: '123');

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    // The failure that used to be invisible: issued a voucher, never told them,
    // nothing on screen to say so. The row is what makes it countable.
    $queued = OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole();

    expect($queued->state)->toBe(OutboxMessageStatus::UNREACHABLE)
        ->and($queued->correlation_id)->toBe($voucher->id)
        // The bad value itself is the diagnosis, so it has to survive.
        ->and($queued->recipient)->toBe('123')
        ->and($queued->error)->toContain('123')
        // Nothing should ever try to send it.
        ->and($queued->state->isRetryable())->toBeFalse()
        ->and($queued->state->isManuallyRetryable())->toBeFalse()
        ->and($queued->state->needsAttention())->toBeTrue();
});

it('records an unreachable beneficiary when no phone number is on record at all', function () {
    Queue::fake();
    $ctx = notificationCtx(phone: '   ');

    app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    expect(OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole()->recipient)->toBe('(none on record)');
});
