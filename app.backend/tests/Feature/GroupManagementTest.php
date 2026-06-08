<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\GroupService;
use App\Services\PermissionsService;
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

function actorWith(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function groupPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
        'district_id' => testDistrict()->id,
        'epa' => 'Area 18',
        'section' => 'Kawale',
    ], testGroupLeaders(), $overrides);
}

it('lets an officer list groups', function () {
    actingAs(actorWith('officer'), 'sanctum')
        ->getJson('/api/v1/groups')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('lets an officer create a group and auto-generates a code', function () {
    $response = actingAs(actorWith('officer'), 'sanctum')
        ->postJson('/api/v1/groups', groupPayload());

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Chimwemwe Club')
        ->assertJsonPath('data.type', 'CLUB')
        ->assertJsonPath('data.status', 'ACTIVE');

    expect($response->json('data.group_code'))->toStartWith('GR-');
    expect($response->json('data.max_members'))->toBe(25);
});

it('validates required group fields', function () {
    actingAs(actorWith('admin'), 'sanctum')
        ->postJson('/api/v1/groups', ['type' => 'INVALID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'name', 'type', 'district_id', 'epa',
            'chairperson_name', 'chairperson_national_id', 'chairperson_phone',
            'secretary_name', 'secretary_national_id', 'secretary_phone',
            'treasurer_name', 'treasurer_national_id', 'treasurer_phone',
        ]);
});

it('starts new groups as PENDING and lets an officer validate them', function () {
    $officer = actorWith('officer');
    $group = (new GroupService)->create(groupPayload(), $officer);

    expect($group->validation_status)->toBe('PENDING');

    actingAs($officer, 'sanctum')
        ->postJson("/api/v1/groups/{$group->id}/validate", ['note' => 'Verified at community meeting'])
        ->assertOk()
        ->assertJsonPath('data.validation_status', 'VALIDATED')
        ->assertJsonPath('data.validation_note', 'Verified at community meeting');

    expect($group->fresh()->validated_by_id)->toBe($officer->id);
});

it('forbids users without groups.validate from validating a group', function () {
    $group = (new GroupService)->create(groupPayload(), actorWith('admin'));

    // dealer role has neither groups.update nor groups.validate
    actingAs(actorWith('dealer'), 'sanctum')
        ->postJson("/api/v1/groups/{$group->id}/validate")
        ->assertForbidden();
});

it('shows a group with enriched member payload (allocation status + voucher counts)', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    // Two members: one will have a redeemed voucher (PARTIAL), one untouched.
    $farmerA = Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-A',
        'full_name' => 'Alice One',
        'national_id' => 'NID-A1',
        'phone' => '0888000001',
        'gender' => 'F',
        'age' => 32,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
    Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-B',
        'full_name' => 'Bob Two',
        'national_id' => 'NID-B1',
        'phone' => '0888000002',
        'gender' => 'M',
        'age' => 41,
        'household_size' => 6,
        'validation_status' => 'PENDING',
    ]);

    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    $package = Package::create([
        'season_id' => $season->id, 'name' => 'NPK', 'type' => 'FERTILIZER', 'is_active' => true,
    ]);
    PackageItem::create([
        'package_id' => $package->id, 'input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50,
    ]);

    Voucher::create([
        'voucher_code' => 'V-RED-1',
        'season_id' => $season->id,
        'package_id' => $package->id,
        'package_type' => 'FERTILIZER',
        'farmer_id' => $farmerA->id,
        'group_id' => $group->id,
        'status' => 'REDEEMED',
        'issued_at' => now()->subDay(),
        'redeemed_at' => now(),
    ]);

    $response = actingAs($admin, 'sanctum')->getJson("/api/v1/groups/{$group->id}");

    $response->assertOk()
        ->assertJsonPath('data.farmers_count', 2)
        ->assertJsonPath('data.redeemed_vouchers_count', 1);

    $members = collect($response->json('data.farmers'))->keyBy('farmer_code');
    expect($members['FARM-A']['allocation_status'])->toBe('PARTIAL');
    expect($members['FARM-B']['allocation_status'])->toBe('NONE');
    // Demographic/biometric fields are now present on each member.
    expect($members['FARM-A']['gender'])->toBe('F');
    expect($members['FARM-A'])->toHaveKeys(['age', 'household_size', 'disability_status', 'biometric_ref']);
});

it('lets an admin update a group', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/groups/{$group->id}", groupPayload(['name' => 'Renamed Club']))
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Club');
});

it('lets an admin delete a group', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/groups/{$group->id}")
        ->assertNoContent();

    expect(Group::find($group->id))->toBeNull();
});

it('forbids dealers from listing groups (no groups.view)', function () {
    actingAs(actorWith('dealer'), 'sanctum')->getJson('/api/v1/groups')->assertForbidden();
});

it('lets M&E read groups (oversight) but not modify them', function () {
    $mne = actorWith('mne');

    actingAs($mne, 'sanctum')->getJson('/api/v1/groups')->assertOk();

    actingAs($mne, 'sanctum')
        ->postJson('/api/v1/groups', groupPayload())
        ->assertForbidden();
});

it('rejects unauthenticated access', function () {
    getJson('/api/v1/groups')->assertUnauthorized();
});
