<?php

use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function adminUnitActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('lets an admin create + list regions', function () {
    $admin = adminUnitActor('admin');

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/admin-units/regions', [
            'code' => 'tst',
            'name' => '  Test Region  ',
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'TST')
        ->assertJsonPath('data.name', 'Test Region');

    actingAs($admin, 'sanctum')
        ->getJson('/api/v1/admin-units/regions')
        ->assertOk()
        ->assertJsonStructure(['data', 'links', 'meta']);
});

it('rejects duplicate region codes', function () {
    $admin = adminUnitActor('admin');
    Region::create(['code' => 'NORTH', 'name' => 'North']);

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/admin-units/regions', ['code' => 'NORTH', 'name' => 'Other'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code']);
});

it('lets an admin update + delete an empty region', function () {
    $admin = adminUnitActor('admin');
    $region = Region::create(['code' => 'RGN', 'name' => 'Region']);

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/admin-units/regions/{$region->id}", [
            'code' => 'RGN', 'name' => 'Renamed Region',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Region');

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/admin-units/regions/{$region->id}")
        ->assertNoContent();

    expect(Region::find($region->id))->toBeNull();
});

it('blocks deleting a region that has districts', function () {
    $admin = adminUnitActor('admin');
    $region = Region::create(['code' => 'CEN', 'name' => 'Central']);
    $district = testDistrict();
    $district->region_id = $region->id;
    $district->save();

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/admin-units/regions/{$region->id}")
        ->assertStatus(422);
});

it('blocks deleting a district that still has dependents', function () {
    $admin = adminUnitActor('admin');
    $epa = testEpa();

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/admin-units/districts/{$epa->district_id}")
        ->assertStatus(422);
});

it('blocks deleting an EPA that has sections', function () {
    $admin = adminUnitActor('admin');
    $section = testSection();

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/admin-units/epas/{$section->epa_id}")
        ->assertStatus(422);
});

it('blocks deleting a village that has farmers', function () {
    $admin = adminUnitActor('admin');
    $village = testVillage();
    $district = testDistrict();
    $group = Group::create(array_merge([
        'name' => 'Test Group', 'group_code' => 'G-001', 'type' => 'VSL',
        'district_id' => $district->id, 'epa_id' => testEpa()->id,
    ], testGroupLeaders()));
    Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'F-001',
        'full_name' => 'A B',
        'national_id' => 'AB12CD34',
        'phone' => '0999111222',
        'gender' => 'M',
        'age' => 30,
        'household_size' => 3,
        'farm_size_ha' => 1.0,
        'disability_status' => 'NONE',
        'village_id' => $village->id,
    ]);

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/admin-units/villages/{$village->id}")
        ->assertStatus(422);
});

it('lets an admin sync sections on a village via the pivot', function () {
    $admin = adminUnitActor('admin');
    $village = testVillage();
    $section = testSection();

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/admin-units/villages/{$village->id}", [
            'gvh_id' => $village->gvh_id,
            'code' => $village->code,
            'name' => $village->name,
            'section_ids' => [$section->id],
        ])
        ->assertOk()
        ->assertJsonPath('data.sections_count', 1);

    expect($village->fresh()->sections()->count())->toBe(1);
});

it('filters EPAs by district_id', function () {
    $admin = adminUnitActor('admin');
    $epa = testEpa();
    // Second district with its own EPA.
    $other = testDistrict('BLK', 'Balaka', '901');
    ExtensionPlanningArea::create(['district_id' => $other->id, 'code' => 'BLK-EPA-1', 'name' => 'Balaka EPA']);

    $response = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/admin-units/epas?district_id='.$epa->district_id)
        ->assertOk();

    $names = collect($response->json('data'))->pluck('name')->all();
    expect($names)->toContain('Test EPA')->not->toContain('Balaka EPA');
});

it('officers can read admin units but cannot modify them', function () {
    $officer = adminUnitActor('officer');

    actingAs($officer, 'sanctum')
        ->getJson('/api/v1/admin-units/regions')
        ->assertOk();

    actingAs($officer, 'sanctum')
        ->postJson('/api/v1/admin-units/regions', ['code' => 'OK', 'name' => 'Nope'])
        ->assertForbidden();
});

it('dealers cannot list admin-unit CRUD endpoints', function () {
    actingAs(adminUnitActor('dealer'), 'sanctum')
        ->getJson('/api/v1/admin-units/regions')
        ->assertOk(); // dealers get locations.view by default
    actingAs(adminUnitActor('dealer'), 'sanctum')
        ->postJson('/api/v1/admin-units/regions', ['code' => 'D', 'name' => 'Nope'])
        ->assertForbidden();
});

it('uppercases + trims codes on store', function () {
    $admin = adminUnitActor('admin');
    $region = Region::create(['code' => 'RGN', 'name' => 'Test region']);

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/admin-units/districts', [
            'region_id' => $region->id,
            'code' => '  abc  ',
            'name' => '  Test District  ',
            'vote_code' => 'vc1',
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'ABC')
        ->assertJsonPath('data.name', 'Test District')
        ->assertJsonPath('data.vote_code', 'VC1');
});

it('allows duplicate vote_codes across districts (split district lines)', function () {
    $admin = adminUnitActor('admin');
    $region = Region::create(['code' => 'CEN', 'name' => 'Central']);
    actingAs($admin, 'sanctum')->postJson('/api/v1/admin-units/districts', [
        'region_id' => $region->id, 'code' => 'LLE', 'vote_code' => '911', 'name' => 'Lilongwe East',
    ])->assertCreated();
    actingAs($admin, 'sanctum')->postJson('/api/v1/admin-units/districts', [
        'region_id' => $region->id, 'code' => 'LLW', 'vote_code' => '911', 'name' => 'Lilongwe West',
    ])->assertCreated();
});
