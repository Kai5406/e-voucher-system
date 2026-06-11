<?php

use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\GroupVillageHead;
use App\Models\Region;
use App\Models\Role;
use App\Models\TraditionalAuthority;
use App\Models\User;
use App\Models\Village;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Database\Seeders\AdminUnitsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    $this->seed(AdminUnitsSeeder::class);
});

function locationsActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('lists regions for any authenticated user with locations.view', function () {
    actingAs(locationsActor('officer'), 'sanctum')
        ->getJson('/api/v1/locations/regions')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('lists districts and optionally filters by region', function () {
    $unfiltered = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson('/api/v1/locations/districts')
        ->assertOk();
    expect(count($unfiltered->json('data')))->toBe(7);

    // Central region (Lilongwe + Dowa) → 4 districts.
    $central = Region::query()->where('name', 'Central')->firstOrFail();
    $filtered = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/districts?region_id={$central->id}")
        ->assertOk();
    expect(count($filtered->json('data')))->toBe(4);
});

it('returns the EPAs of a district', function () {
    $llw = District::query()->where('code', 'LLW')->firstOrFail();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/epas?district_id={$llw->id}")
        ->assertOk();

    expect(count($response->json('data')))->toBe(23);
});

it('returns the TAs of a district', function () {
    $llw = District::query()->where('code', 'LLW')->firstOrFail();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/tas?district_id={$llw->id}")
        ->assertOk();

    expect(count($response->json('data')))->toBe(20);
});

it('returns the GVHs of a TA', function () {
    $ta = TraditionalAuthority::query()->first();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/gvhs?ta_id={$ta->id}")
        ->assertOk();

    expect(count($response->json('data')))->toBeGreaterThan(0);
});

it('returns the villages of a GVH', function () {
    $gvh = GroupVillageHead::query()->first();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/villages?gvh_id={$gvh->id}")
        ->assertOk();

    expect(count($response->json('data')))->toBeGreaterThan(0);
});

it('returns the sections of an EPA', function () {
    $epa = ExtensionPlanningArea::query()->first();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/sections?epa_id={$epa->id}")
        ->assertOk();

    expect(count($response->json('data')))->toBeGreaterThan(0);
});

it('returns sections-for-village through the pivot', function () {
    // Pick a village that has at least one pivot row.
    $village = Village::query()
        ->whereHas('sections')
        ->first();
    expect($village)->not->toBeNull();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/sections-for-village?village_id={$village->id}")
        ->assertOk();

    expect(count($response->json('data')))->toBeGreaterThan(0);
});

it('rejects EPA lookup without a district_id', function () {
    actingAs(locationsActor('officer'), 'sanctum')
        ->getJson('/api/v1/locations/epas')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['district_id']);
});

it('rejects unauthenticated requests', function () {
    getJson('/api/v1/locations/regions')->assertUnauthorized();
});

it('forbids roles without locations.view', function () {
    // Strip the default grant from `dealer` to simulate a role without
    // the permission, since the catalog now grants it to dealers too.
    $dealerRole = Role::where('name', 'dealer')->firstOrFail();
    $dealerRole->revokePermissionTo('locations.view');
    $dealerRole = $dealerRole->fresh();

    $dealer = User::factory()->create();
    $dealer->assignRole($dealerRole);

    actingAs($dealer, 'sanctum')
        ->getJson('/api/v1/locations/regions')
        ->assertForbidden();
});

it('respects region filter — only Northern districts when region_id is North', function () {
    $north = Region::query()->where('name', 'North')->firstOrFail();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/districts?region_id={$north->id}")
        ->assertOk();

    $codes = collect($response->json('data'))->pluck('code')->all();
    expect($codes)->toContain('MZN')
        ->and($codes)->toContain('MZS')
        ->and($codes)->not->toContain('BLK')
        ->and($codes)->not->toContain('LLW');
});

it('sections-for-village returns rows that all have epa_id set', function () {
    $village = Village::query()->whereHas('sections')->first();

    $response = actingAs(locationsActor('officer'), 'sanctum')
        ->getJson("/api/v1/locations/sections-for-village?village_id={$village->id}")
        ->assertOk();

    foreach ($response->json('data') as $row) {
        expect($row['epa_id'])->not->toBeEmpty();
    }
});
