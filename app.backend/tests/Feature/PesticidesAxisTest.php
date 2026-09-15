<?php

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
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    $this->season = Season::create(['name' => '2026/27', 'year' => 2026, 'is_active' => true]);
    $this->group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Kazomba Club',
        'type' => 'CLUB',
        'max_members' => 100,
    ]));
    clearForAllocation($this->group);
});

function axisAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * @param  list<string>|null  $covers
 */
function axisPackage(string $type, ?array $covers = null, string $name = 'Pack'): Package
{
    return (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => $name,
        'type' => $type,
        'covers' => $covers,
        'items' => [['input_name' => 'Input', 'unit' => 'kg', 'quantity' => 1]],
    ]);
}

function axisFarmer(Group $group, string $name = 'Tamara Nyirenda'): Farmer
{
    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => $name,
        'national_id' => strtoupper(substr(md5($name.uniqid()), 0, 8)),
        'phone' => '0999100001',
        'gender' => 'F',
        'age' => 41,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
}

function issue(Farmer $farmer, Package $package): Voucher
{
    return app(VoucherService::class)->allocate(['farmer_id' => $farmer->id, 'package_id' => $package->id]);
}

// ─────────────────────────────────────────────────────────────────────────────
// A package says what it covers
// ─────────────────────────────────────────────────────────────────────────────

it('accepts pesticides as a package type that covers only pesticides', function () {
    $response = actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/packages', [
            'season_id' => $this->season->id,
            'name' => 'Fall Armyworm Pack',
            'type' => 'PESTICIDES',
            // Sent by a client that does not know better: ignored, a single
            // type covers itself.
            'covers' => ['FERTILIZER', 'SEEDS'],
            'items' => [['input_name' => 'Cypermethrin', 'unit' => 'l', 'quantity' => 1]],
        ])
        ->assertCreated();

    expect($response->json('data.type'))->toBe('PESTICIDES')
        ->and($response->json('data.covers'))->toBe(['PESTICIDES']);
});

it('lets a combo cover any two or three axes, and means fertilizer and seeds when not told', function () {
    $all = actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/packages', [
            'season_id' => $this->season->id,
            'name' => 'Everything Pack',
            'type' => 'COMBO',
            'covers' => ['SEEDS', 'PESTICIDES', 'FERTILIZER'],
            'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
        ])
        ->assertCreated();
    expect($all->json('data.covers'))->toBe(['FERTILIZER', 'SEEDS', 'PESTICIDES']);

    $classic = actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/packages', [
            'season_id' => $this->season->id,
            'name' => 'Classic Combo',
            'type' => 'COMBO',
            'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
        ])
        ->assertCreated();
    expect($classic->json('data.covers'))->toBe(['FERTILIZER', 'SEEDS']);

    // A combo of one thing is not a combo.
    actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/packages', [
            'season_id' => $this->season->id,
            'name' => 'Not a combo',
            'type' => 'COMBO',
            'covers' => ['PESTICIDES'],
            'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['covers']);

    actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/packages', [
            'season_id' => $this->season->id,
            'name' => 'Made up',
            'type' => 'COMBO',
            'covers' => ['FERTILIZER', 'HERBICIDES'],
            'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['covers.1']);
});

it('freezes the type and coverage once vouchers exist, but not the name', function () {
    $package = axisPackage('COMBO', ['FERTILIZER', 'SEEDS'], 'Season Combo');
    issue(axisFarmer($this->group), $package);

    $service = new PackageService;
    $base = [
        'season_id' => $this->season->id,
        'name' => 'Season Combo (renamed)',
        'type' => 'COMBO',
        'covers' => ['FERTILIZER', 'SEEDS'],
        'items' => [['input_name' => 'Input', 'unit' => 'kg', 'quantity' => 1]],
    ];

    $service->update($package, $base);
    expect($package->fresh()->name)->toBe('Season Combo (renamed)');

    expect(fn () => $service->update($package, [...$base, 'covers' => ['FERTILIZER', 'SEEDS', 'PESTICIDES']]))
        ->toThrow(ValidationException::class, 'cannot change');
    expect(fn () => $service->update($package, [...$base, 'type' => 'PESTICIDES']))
        ->toThrow(ValidationException::class, 'cannot change');
});

// ─────────────────────────────────────────────────────────────────────────────
// Pesticides is its own entitlement
// ─────────────────────────────────────────────────────────────────────────────

it('issues fertilizer, seeds and pesticides to the same farmer in one season, and calls that FULL', function () {
    $farmer = axisFarmer($this->group);
    $fert = axisPackage('FERTILIZER', name: 'Fert');
    $seed = axisPackage('SEEDS', name: 'Seed');
    $pest = axisPackage('PESTICIDES', name: 'Pest');

    $status = fn () => (new AllocationStatusService)->statusesFor(collect([$farmer]))[$farmer->id];

    expect($status())->toBe('NONE');
    issue($farmer, $fert);
    expect($status())->toBe('PARTIAL');
    issue($farmer, $seed);
    // Not FULL yet: this season also offers pesticides.
    expect($status())->toBe('PARTIAL');
    issue($farmer, $pest);
    expect($status())->toBe('FULL')
        ->and(Voucher::where('farmer_id', $farmer->id)->count())->toBe(3);
});

it('refuses a second pesticides voucher', function () {
    $farmer = axisFarmer($this->group);
    issue($farmer, axisPackage('PESTICIDES', name: 'Pest A'));

    actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => axisPackage('PESTICIDES', name: 'Pest B')->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.package_id.0', fn (string $m) => str_contains($m, 'Already holds PESTICIDES voucher'));
});

it('lets a fertilizer-and-seeds combo holder still receive pesticides', function () {
    $farmer = axisFarmer($this->group);
    issue($farmer, axisPackage('COMBO', ['FERTILIZER', 'SEEDS'], 'Classic Combo'));

    actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => axisPackage('PESTICIDES', name: 'Pest')->id,
        ])
        ->assertCreated();
});

it('refuses pesticides to a farmer whose combo already includes them, and says so', function () {
    $farmer = axisFarmer($this->group);
    issue($farmer, axisPackage('COMBO', ['FERTILIZER', 'SEEDS', 'PESTICIDES'], 'Everything Combo'));

    $response = actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => axisPackage('PESTICIDES', name: 'Pest')->id,
        ])
        ->assertStatus(422);

    expect($response->json('errors.package_id.0'))->toEndWith('which already covers pesticides.');
});

it('refuses a combo that overlaps what the farmer already holds, naming the overlap', function () {
    $farmer = axisFarmer($this->group);
    issue($farmer, axisPackage('PESTICIDES', name: 'Pest'));

    $response = actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => axisPackage('COMBO', ['SEEDS', 'PESTICIDES'], 'Seed + Pest')->id,
        ])
        ->assertStatus(422);

    expect($response->json('errors.package_id.0'))->toEndWith('which already covers pesticides.');

    // But a combo that shares nothing with it is fine.
    actingAs(axisAdmin(), 'sanctum')
        ->postJson('/api/v1/vouchers', [
            'farmer_id' => $farmer->id,
            'package_id' => axisPackage('COMBO', ['FERTILIZER', 'SEEDS'], 'Classic')->id,
        ])
        ->assertCreated();
});

it('holds the axis rule in the database, across package types', function () {
    // A COMBO covering fertilizer and a FERTILIZER voucher have different
    // types, so the old per-type index let them through; the per-axis index
    // does not. Written straight past the service, as a stray script would.
    $farmer = axisFarmer($this->group);
    $combo = issue($farmer, axisPackage('COMBO', ['FERTILIZER', 'SEEDS'], 'Combo'));
    $fert = axisPackage('FERTILIZER', name: 'Fert');

    expect(fn () => Voucher::create([
        'voucher_code' => 'V-AXIS0001',
        'season_id' => $combo->season_id,
        'package_id' => $fert->id,
        'package_type' => 'FERTILIZER',
        'covers_fertilizer' => true,
        'farmer_id' => $farmer->id,
        'group_id' => $farmer->group_id,
        'status' => 'ISSUED',
        'issued_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('copies the coverage onto the voucher so a later package edit cannot move it', function () {
    $farmer = axisFarmer($this->group);
    $package = axisPackage('COMBO', ['FERTILIZER', 'PESTICIDES'], 'Fert + Pest');
    $voucher = issue($farmer, $package);

    expect($voucher->covers())->toBe(['FERTILIZER', 'PESTICIDES'])
        ->and($voucher->fresh()->covers_seeds)->toBeFalse();

    $data = actingAs(axisAdmin(), 'sanctum')
        ->getJson('/api/v1/vouchers/'.$voucher->id)
        ->assertOk()
        ->json('data');
    expect($data['covers'])->toBe(['FERTILIZER', 'PESTICIDES']);
});

// ─────────────────────────────────────────────────────────────────────────────
// FULL means everything the season offers
// ─────────────────────────────────────────────────────────────────────────────

it('calls a farmer FULL against what the season actually offers', function () {
    $farmer = axisFarmer($this->group);
    issue($farmer, axisPackage('COMBO', ['FERTILIZER', 'SEEDS'], 'Classic Combo'));

    $status = fn () => (new AllocationStatusService)->statusesFor(collect([$farmer]))[$farmer->id];

    // Nothing else on offer: the combo is everything.
    expect($status())->toBe('FULL');

    // A pesticides package appears: the same farmer is now owed one.
    $pest = axisPackage('PESTICIDES', name: 'Pest');
    expect($status())->toBe('PARTIAL');

    // Retired again (out of stock, or a mistake): not owed after all.
    $pest->forceFill(['is_active' => false])->save();
    expect($status())->toBe('FULL');
});
