<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Services\AllocationStatusService;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function voucherActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @return array{season: Season, package: Package, group: Group, farmer: Farmer}
 */
function setupVoucherCtx(string $packageType = 'FERTILIZER'): array
{
    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => $season->id,
        'name' => 'Starter Pack',
        'type' => $packageType,
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
    ]));
    clearForAllocation($group);

    $farmer = (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'John Phiri',
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]);

    return compact('season', 'package', 'group', 'farmer');
}

it('lets an admin allocate a voucher to a validated farmer', function () {
    $ctx = setupVoucherCtx();

    $response = actingAs(voucherActor('admin'), 'sanctum')->postJson('/api/v1/vouchers', [
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'ISSUED')
        ->assertJsonPath('data.package_type', 'FERTILIZER');

    expect($response->json('data.voucher_code'))->toStartWith('V-');
});

it('rejects a duplicate package allocation for the same farmer', function () {
    $ctx = setupVoucherCtx();
    $admin = voucherActor('admin');
    $payload = ['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['package']->id];

    actingAs($admin, 'sanctum')->postJson('/api/v1/vouchers', $payload)->assertCreated();
    actingAs($admin, 'sanctum')->postJson('/api/v1/vouchers', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['package_id']);
});

it('rejects allocation when the farmer is not validated', function () {
    $ctx = setupVoucherCtx();
    $ctx['farmer']->update(['validation_status' => 'PENDING']);

    actingAs(voucherActor('admin'), 'sanctum')->postJson('/api/v1/vouchers', [
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['farmer_id']);
});

it('lets an admin cancel a voucher', function () {
    $ctx = setupVoucherCtx();
    $admin = voucherActor('admin');
    $voucher = actingAs($admin, 'sanctum')->postJson('/api/v1/vouchers', [
        'farmer_id' => $ctx['farmer']->id,
        'package_id' => $ctx['package']->id,
    ])->json('data');

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/vouchers/{$voucher['id']}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'CANCELLED');
});

it('lets officers and M&E read vouchers (oversight) but not allocate them', function () {
    $ctx = setupVoucherCtx();
    $payload = ['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['package']->id];

    foreach (['officer', 'mne'] as $role) {
        actingAs(voucherActor($role), 'sanctum')->getJson('/api/v1/vouchers')->assertOk();
        actingAs(voucherActor($role), 'sanctum')
            ->postJson('/api/v1/vouchers', $payload)
            ->assertForbidden();
    }
});

it('rejects unauthenticated voucher access', function () {
    getJson('/api/v1/vouchers')->assertUnauthorized();
});

it('AllocationStatusService returns NONE when farmer has no vouchers', function () {
    $ctx = setupVoucherCtx();
    expect((new AllocationStatusService)->statusesFor(collect([$ctx['farmer']]))[$ctx['farmer']->id])->toBe('NONE');
});

it('AllocationStatusService returns PARTIAL when the season offers more than the farmer holds', function () {
    $ctx = setupVoucherCtx();
    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['package']->id]);

    // Fertilizer is all this season offers so far: that is everything.
    expect((new AllocationStatusService)->statusesFor(collect([$ctx['farmer']]))[$ctx['farmer']->id])->toBe('FULL');

    // A seeds package appears; now the farmer is owed one.
    (new PackageService)->create([
        'season_id' => $ctx['package']->season_id,
        'name' => 'Seed Pack',
        'type' => 'SEEDS',
        'items' => [['input_name' => 'Hybrid Maize Seed', 'unit' => 'kg', 'quantity' => 10]],
    ]);
    expect((new AllocationStatusService)->statusesFor(collect([$ctx['farmer']]))[$ctx['farmer']->id])->toBe('PARTIAL');
});

it('AllocationStatusService returns FULL when both fertilizer and seeds are covered', function () {
    $ctx = setupVoucherCtx();
    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['package']->id]);

    $seedsPackage = (new PackageService)->create([
        'season_id' => $ctx['season']->id,
        'name' => 'Maize Seeds',
        'type' => 'SEEDS',
        'items' => [['input_name' => 'Hybrid Maize', 'unit' => 'kg', 'quantity' => 5]],
    ]);
    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $seedsPackage->id]);

    expect((new AllocationStatusService)->statusesFor(collect([$ctx['farmer']]))[$ctx['farmer']->id])->toBe('FULL');
});

it('AllocationStatusService returns FULL for a single COMBO voucher', function () {
    $ctx = setupVoucherCtx('COMBO');
    app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['package']->id]);

    expect((new AllocationStatusService)->statusesFor(collect([$ctx['farmer']]))[$ctx['farmer']->id])->toBe('FULL');
});

it('AllocationStatusService ignores CANCELLED vouchers', function () {
    $ctx = setupVoucherCtx();
    $voucher = app(VoucherService::class)->allocate(['farmer_id' => $ctx['farmer']->id, 'package_id' => $ctx['package']->id]);
    app(VoucherService::class)->cancel($voucher);

    expect((new AllocationStatusService)->statusesFor(collect([$ctx['farmer']]))[$ctx['farmer']->id])->toBe('NONE');
});

it('generates codes with no visually confusable characters', function () {
    $ctx = setupVoucherCtx();

    // 25 codes is 200 sampled characters — if the generator ever went back to
    // a full alphanumeric alphabet, a 0, O, 1 or I would be a near certainty.
    $codes = collect();

    for ($i = 0; $i < 25; $i++) {
        $farmer = (new FarmerService)->create([
            'group_id' => $ctx['group']->id,
            'full_name' => 'Beneficiary '.$i,
            'national_id' => 'NID-'.uniqid().$i,
            'phone' => '0888123456',
            'gender' => 'M',
            'age' => 30,
            'household_size' => 4,
            'validation_status' => 'VALIDATED',
        ]);

        $codes->push(app(VoucherService::class)->allocate([
            'farmer_id' => $farmer->id,
            'package_id' => $ctx['package']->id,
        ])->voucher_code);
    }

    foreach ($codes as $code) {
        // The code is read down a phone line, copied onto a paper register and
        // typed by a third person. 0 vs O and 1 vs I must not be a coin toss.
        expect($code)->toMatch('/^V-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{8}$/');
    }

    expect($codes->unique())->toHaveCount(25);
});
