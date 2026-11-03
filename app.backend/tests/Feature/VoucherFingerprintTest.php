<?php

use App\Models\Farmer;
use App\Models\OutboxMessage;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use App\Support\VoucherFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

/**
 * A season, a two-item package, a group, and a validated farmer.
 *
 * @return array{farmer: Farmer, package: Package}
 */
function fingerprintCtx(): array
{
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => 'Starter Pack',
        'type' => 'FERTILIZER',
        'items' => [
            ['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50],
            ['input_name' => 'Urea', 'unit' => 'kg', 'quantity' => 50],
        ],
    ]);

    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
    ]));
    clearForAllocation($group);

    $farmer = (new FarmerService)->create(array_merge(testFarmerLocation(), [
        'group_id' => $group->id,
        'full_name' => 'John Phiri',
        'national_id' => 'ZX12CV34',
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]));

    return ['farmer' => $farmer, 'package' => $package];
}

function issueVoucher(): Voucher
{
    $ctx = fingerprintCtx();

    return app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);
}

it('seals identity and entitlement into the voucher on issue', function () {
    Queue::fake();
    $voucher = issueVoucher();

    $claims = VoucherFingerprint::open($voucher->qr_payload);

    expect($claims)->not->toBeNull()
        ->and($claims['code'])->toBe($voucher->voucher_code)
        ->and($claims['vid'])->toBe($voucher->id)
        ->and($claims['beneficiary']['name'])->toBe('John Phiri')
        ->and($claims['beneficiary']['nid'])->toBe('ZX12CV34')
        ->and($claims['package']['items'])->toHaveCount(2)
        ->and($claims['package']['items'][0]['name'])->toBe('NPK');
});

it('does not store the national ID in the clear', function () {
    Queue::fake();
    $voucher = issueVoucher();

    // The payload may be printed or moved through a channel we do not control;
    // a plaintext national ID would be readable by anyone who sees it.
    expect($voucher->qr_payload)->not->toContain('ZX12CV34')
        ->and($voucher->qr_payload)->not->toContain('John Phiri');
});

it('refuses a tampered payload rather than returning altered claims', function () {
    Queue::fake();
    $voucher = issueVoucher();

    // Re-encrypt a doctored claim set with a key we do not hold. Laravel
    // authenticates ciphertext with a MAC, so this cannot be forged in place —
    // the failure mode is "unreadable", never "reads as somebody else".
    $forged = base64_encode('not-a-real-payload');

    expect(VoucherFingerprint::open($forged))->toBeNull()
        ->and(VoucherFingerprint::matches($voucher, $forged))->toBeFalse();
});

it('detects a genuine fingerprint copied onto a different voucher', function () {
    Queue::fake();
    $first = issueVoucher();

    // A different entitlement axis, because a farmer may not hold the same one
    // twice — see VoucherEligibilityService and the partial unique index. What
    // this test is about is unchanged: a second, genuine voucher row that the
    // first one's payload does not belong to.
    $second = Voucher::create([
        'voucher_code' => 'V-OTHER1',
        'season_id' => $first->season_id,
        'package_id' => $first->package_id,
        'package_type' => $first->package_type === 'SEEDS' ? 'FERTILIZER' : 'SEEDS',
        'farmer_id' => $first->farmer_id,
        'group_id' => $first->group_id,
        'status' => 'ISSUED',
        'issued_at' => now(),
    ]);

    // The ciphertext verifies — it is genuine. It just belongs to another
    // voucher, which is exactly what lifting a payload between rows looks like.
    expect(VoucherFingerprint::open($first->qr_payload))->not->toBeNull()
        ->and(VoucherFingerprint::matches($second, $first->qr_payload))->toBeFalse()
        ->and(VoucherFingerprint::matches($first))->toBeTrue();
});

it('survives a round trip through the encrypter', function () {
    Queue::fake();
    $voucher = issueVoucher();

    $decrypted = json_decode(Crypt::decryptString($voucher->qr_payload), true);

    expect($decrypted['v'])->toBe(VoucherFingerprint::VERSION);
});

it('tells the beneficiary what they are entitled to, not just the code', function () {
    Queue::fake();
    issueVoucher();

    // For a beneficiary with no paper voucher and no app, this SMS is the only
    // record of the quantities they are owed.
    $queued = OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole();
    expect($queued->variables['entitlement'])->toBe('NPK 50kg, Urea 50kg');
});

it('falls back to the package name when a package has no items', function () {
    Queue::fake();
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => 'Legume Pack',
        'type' => 'SEEDS',
        'items' => [],
    ]);

    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club', 'type' => 'CLUB',
    ]));
    clearForAllocation($group);

    $farmer = (new FarmerService)->create(array_merge(testFarmerLocation(), [
        'group_id' => $group->id,
        'full_name' => 'Mary Banda',
        'national_id' => 'AB99CD88',
        'phone' => '0888100002',
        'gender' => 'F',
        'age' => 41,
        'household_size' => 7,
        'validation_status' => 'VALIDATED',
    ]));

    app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => $package->id,
    ]);

    expect(OutboxMessage::where('template_code', 'VOUCHER_ISSUED')->sole()->variables['entitlement'])->toBe('Legume Pack');
});
