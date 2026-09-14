<?php

use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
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

function seasonActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('lets an admin list seasons', function () {
    actingAs(seasonActor('admin'), 'sanctum')
        ->getJson('/api/v1/seasons')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('lets an admin create a season', function () {
    actingAs(seasonActor('admin'), 'sanctum')
        ->postJson('/api/v1/seasons', [
            'name' => '2025/26',
            'year' => 2025,
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', '2025/26')
        ->assertJsonPath('data.is_active', true);
});

it('keeps only one season active at a time', function () {
    $admin = seasonActor('admin');

    $first = actingAs($admin, 'sanctum')->postJson('/api/v1/seasons', [
        'name' => '2024/25', 'year' => 2024, 'is_active' => true,
    ])->json('data');

    actingAs($admin, 'sanctum')->postJson('/api/v1/seasons', [
        'name' => '2025/26', 'year' => 2025, 'is_active' => true,
    ])->assertCreated();

    expect(Season::find($first['id'])->is_active)->toBeFalse();
});

it('rejects duplicate season names', function () {
    $admin = seasonActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/seasons', ['name' => 'Same', 'year' => 2025])->assertCreated();
    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/seasons', ['name' => 'Same', 'year' => 2026])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

it('lets an admin update a season', function () {
    $admin = seasonActor('admin');
    $season = actingAs($admin, 'sanctum')->postJson('/api/v1/seasons', [
        'name' => 'Initial', 'year' => 2025,
    ])->json('data');

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/seasons/{$season['id']}", ['name' => 'Renamed', 'year' => 2025])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed');
});

it('lets an admin delete a season', function () {
    $admin = seasonActor('admin');
    $season = actingAs($admin, 'sanctum')->postJson('/api/v1/seasons', [
        'name' => 'Gone', 'year' => 2025,
    ])->json('data');

    actingAs($admin, 'sanctum')->deleteJson("/api/v1/seasons/{$season['id']}")->assertNoContent();
    expect(Season::find($season['id']))->toBeNull();
});

it('refuses to delete a season that has packages, and keeps the packages', function () {
    // packages and vouchers cascade on the season key, so a delete that got
    // through would take every voucher of the season with it. The refusal has
    // to name what is attached, because "cannot delete" alone sends the admin
    // looking for a checkbox that does not exist.
    $admin = seasonActor('admin');
    $season = Season::create(['name' => 'Kept', 'year' => 2026, 'is_active' => false]);
    $package = Package::create(['season_id' => $season->id, 'name' => 'Basal', 'type' => 'FERTILIZER']);

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/seasons/{$season->id}")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['season'])
        ->assertJsonFragment(['season' => ['This season cannot be deleted: it has 1 package and 0 vouchers attached. Mark it inactive instead.']]);

    expect(Season::find($season->id))->not->toBeNull()
        ->and(Package::find($package->id))->not->toBeNull();
});

it('lets officers and M&E read seasons (oversight) but not modify them', function () {
    foreach (['officer', 'mne'] as $role) {
        actingAs(seasonActor($role), 'sanctum')->getJson('/api/v1/seasons')->assertOk();
        actingAs(seasonActor($role), 'sanctum')
            ->postJson('/api/v1/seasons', ['name' => 'New', 'year' => 2027])
            ->assertForbidden();
    }
});

it('forbids dealers from listing seasons (no seasons.view)', function () {
    actingAs(seasonActor('dealer'), 'sanctum')->getJson('/api/v1/seasons')->assertForbidden();
});

it('rejects unauthenticated season access', function () {
    getJson('/api/v1/seasons')->assertUnauthorized();
});
