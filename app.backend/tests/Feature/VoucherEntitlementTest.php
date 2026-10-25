<?php

use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\AllocationStatusService;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\RedemptionService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    $this->season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    $this->group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
        'max_members' => 100,
    ]));

    // Cleared by default; the tests that exercise the gate set it back.
    clearForAllocation($this->group);
});

function entitlementAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

function packageOfType(string $type, string $name = 'Pack'): Package
{
    return (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => $name,
        'type' => $type,
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);
}

function validatedFarmer(Group $group, string $name = 'John Phiri'): Farmer
{
    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => $name,
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]);
}

it('refuses a second voucher for the same entitlement, even from another package', function () {
    // The rule is about the entitlement, not the package row. Two fertilizer
    // packages in one season are still one fertilizer entitlement, and the old
    // per-package check let this straight through.
    $farmer = validatedFarmer($this->group);
    $first = packageOfType('FERTILIZER', 'Starter Pack');
    $second = packageOfType('FERTILIZER', 'Top-up Pack');

    app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => $first->id,
    ]);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => $second->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('package_id');

    expect(Voucher::count())->toBe(1);
});

it('still allows a fertilizer and a seeds voucher in the same season', function () {
    // The split-package case the whole FULL/PARTIAL model rests on. A rule of
    // "one voucher per farmer per season" would break this.
    $farmer = validatedFarmer($this->group);
    $admin = entitlementAdmin();

    foreach (['FERTILIZER', 'SEEDS'] as $type) {
        actingAs($admin, 'sanctum')
            ->postJson('/api/v1/vouchers', [
                'farmer_id' => $farmer->id,
                'package_id' => packageOfType($type, $type.' Pack')->id,
            ])
            ->assertCreated();
    }

    expect(Voucher::count())->toBe(2)
        ->and((new AllocationStatusService)->statusesFor(collect([$farmer]))[$farmer->id])->toBe('FULL');
});

it('treats a combo as covering both axes', function () {
    $farmer = validatedFarmer($this->group);

    app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => packageOfType('COMBO', 'Combo Pack')->id,
    ]);

    // A combo already covers fertilizer, so a fertilizer voucher on top is a
    // double entitlement even though the package types differ.
    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('FERTILIZER', 'Starter Pack')->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('package_id');
});

it('refuses a combo to a farmer who already holds one of its axes', function () {
    $farmer = validatedFarmer($this->group);

    app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => packageOfType('SEEDS', 'Seed Pack')->id,
    ]);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('COMBO', 'Combo Pack')->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('package_id');
});

it('frees the entitlement when a voucher is cancelled', function () {
    // Cancelling is the escape hatch — an allocation to the wrong person has to
    // be correctable, and that is the only thing that releases the axis.
    $farmer = validatedFarmer($this->group);
    $vouchers = app(VoucherService::class);

    $first = $vouchers->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => packageOfType('FERTILIZER', 'Starter Pack')->id,
    ]);
    $vouchers->cancel($first);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('FERTILIZER', 'Replacement Pack')->id,
        ])
        ->assertCreated();
});

it('keeps the entitlement occupied after redemption', function () {
    // A farmer who has already collected must not be issued a second voucher.
    // Redeeming is the point at which a duplicate becomes worth stealing.
    $farmer = validatedFarmer($this->group);
    $package = packageOfType('FERTILIZER', 'Starter Pack');
    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => $package->id,
    ]);

    $dealer = AgroDealer::create(array_merge(testLocation(), [
        'shop_code' => 'AD-001',
        'shop_name' => 'Kanengo Agro Supplies',
        'owner_name' => 'Grace Mhone',
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]));
    app(RedemptionService::class)->redeem([
        'voucher_id' => $voucher->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $dealer->id,
    ]);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('FERTILIZER', 'Second Pack')->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('package_id');
});

it('refuses to cancel a voucher that has already been redeemed', function () {
    // Otherwise cancelling hands back an entitlement the beneficiary has
    // physically collected against, and they can be issued another.
    $farmer = validatedFarmer($this->group);
    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => packageOfType('FERTILIZER', 'Starter Pack')->id,
    ]);

    $dealer = AgroDealer::create(array_merge(testLocation(), [
        'shop_code' => 'AD-002',
        'shop_name' => 'Area 25 Agro',
        'owner_name' => 'Peter Banda',
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]));
    app(RedemptionService::class)->redeem([
        'voucher_id' => $voucher->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $dealer->id,
    ]);

    expect(fn () => app(VoucherService::class)->cancel($voucher->fresh()))
        ->toThrow(ValidationException::class);

    expect($voucher->fresh()->status)->toBe('REDEEMED');
});

it('reports the refusal against the field the user can change', function () {
    // An unvalidated farmer is a farmer problem; a clashing entitlement is a
    // package problem. The allocation form puts each message on its own field,
    // so they must not be collapsed onto one.
    $pending = (new FarmerService)->create([
        'group_id' => $this->group->id,
        'full_name' => 'Alinafe Zimba',
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888777666',
        'gender' => 'F',
        'age' => 29,
        'household_size' => 3,
    ]);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $pending->id,
            'package_id' => packageOfType('FERTILIZER', 'Starter Pack')->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('farmer_id');
});

it('lets the database arbitrate two allocations that race', function () {
    // The service check is a read followed by a write, so two concurrent calls
    // can both read "clear". Simulated here by writing straight past both the
    // FormRequest and the service, which is also what a stray script would do.
    $farmer = validatedFarmer($this->group);
    $package = packageOfType('FERTILIZER', 'Starter Pack');
    $first = app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => $package->id,
    ]);

    expect(fn () => Voucher::create([
        'voucher_code' => 'V-RACE0001',
        'season_id' => $first->season_id,
        'package_id' => $first->package_id,
        'package_type' => $first->package_type,
        'farmer_id' => $first->farmer_id,
        'group_id' => $first->group_id,
        'status' => 'ISSUED',
        'issued_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

/**
 * A farmer at a given point in the validation workflow.
 */
function farmerWithStatus(Group $group, string $status): Farmer
{
    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Ellen Nkhoma',
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 41,
        'household_size' => 4,
        'validation_status' => $status,
    ]);
}

it('refuses an individual allocation at every stage short of validated', function (string $status) {
    $farmer = farmerWithStatus($this->group, $status);
    $package = packageOfType('FERTILIZER');

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => $package->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('farmer_id');

    expect(Voucher::count())->toBe(0);
})->with(['PENDING', 'REJECTED', 'DEREGISTERED']);

it('tells a rejected farmer apart from one nobody has got to yet', function () {
    // Both are refusals, but they are not the same problem: one needs somebody
    // to do the validation, the other needs the rejection revisited. A single
    // "must be validated" for both sends the officer to the wrong place.
    $package = packageOfType('FERTILIZER');

    $pendingMessage = actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => farmerWithStatus($this->group, 'PENDING')->id,
            'package_id' => $package->id,
        ])->json('errors.farmer_id.0');

    $rejectedMessage = actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => farmerWithStatus($this->group, 'REJECTED')->id,
            'package_id' => $package->id,
        ])->json('errors.farmer_id.0');

    expect($pendingMessage)->toContain('not been validated')
        ->and($rejectedMessage)->toContain('rejected')
        ->and($rejectedMessage)->not->toBe($pendingMessage);
});

it('refuses at the service too, not only at the request', function () {
    // The controller is not the only caller — the group run goes straight to
    // the service, and so would any future import.
    $farmer = farmerWithStatus($this->group, 'REJECTED');
    $package = packageOfType('FERTILIZER');

    expect(fn () => app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => $package->id,
    ]))->toThrow(ValidationException::class);

    expect(Voucher::count())->toBe(0);
});

it('refuses an individual allocation when the farmer\'s group is not validated', function () {
    // The group is the roster. A farmer validated inside an unchecked roster is
    // still an unchecked roster, so the group gate has to hold on the single
    // allocation path too — otherwise it is one dropdown away from irrelevant.
    $this->group->forceFill(['validation_status' => 'PENDING', 'validated_at' => null])->save();
    $farmer = validatedFarmer($this->group);
    $package = packageOfType('FERTILIZER');

    $response = actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => $package->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('farmer_id');

    // Names the group, because "the group" is not something an officer can look
    // up from an error message.
    expect($response->json('errors.farmer_id.0'))->toContain('Chimwemwe Club');
    expect(Voucher::count())->toBe(0);
});

it('refuses an individual allocation when the group is suspended', function () {
    $this->group->forceFill([
        'validation_status' => 'VALIDATED',
        'validated_at' => now(),
        'status' => 'SUSPENDED',
    ])->save();
    $farmer = validatedFarmer($this->group);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('FERTILIZER')->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('farmer_id');

    expect(Voucher::count())->toBe(0);
});

it('reports the group before the farmer when both are unvalidated', function () {
    // Validating this one farmer would leave the officer exactly as stuck, so
    // the broader blocker is the one worth naming.
    $this->group->forceFill(['validation_status' => 'PENDING'])->save();
    $farmer = farmerWithStatus($this->group, 'PENDING');

    $message = actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('FERTILIZER')->id,
        ])->json('errors.farmer_id.0');

    expect($message)->toContain('group');
});

it('allocates normally once the group is validated', function () {
    // The gate must open again, or it is just a wall.
    $this->group->forceFill([
        'validation_status' => 'VALIDATED',
        'validated_at' => now(),
    ])->save();
    $farmer = validatedFarmer($this->group);

    actingAs(entitlementAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => packageOfType('FERTILIZER')->id,
        ])
        ->assertCreated();

    expect(Voucher::count())->toBe(1);
});
