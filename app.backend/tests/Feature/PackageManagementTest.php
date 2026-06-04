<?php

use App\Models\Package;
use App\Models\PackageItem;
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

function packageActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function seedSeason(array $overrides = []): Season
{
    return Season::create(array_merge([
        'name' => '2025/26',
        'year' => 2025,
        'is_active' => true,
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function packagePayload(string $seasonId, array $overrides = []): array
{
    return array_merge([
        'season_id' => $seasonId,
        'name' => 'Maize Starter',
        'type' => 'COMBO',
        'items' => [
            ['input_name' => 'NPK Fertilizer', 'unit' => 'kg', 'quantity' => 50],
            ['input_name' => 'Hybrid Maize Seed', 'unit' => 'kg', 'quantity' => 5],
        ],
    ], $overrides);
}

it('lets an admin create a package with items', function () {
    $season = seedSeason();

    $response = actingAs(packageActor('admin'), 'sanctum')
        ->postJson('/api/v1/packages', packagePayload($season->id));

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Maize Starter')
        ->assertJsonPath('data.type', 'COMBO')
        ->assertJsonPath('data.items.0.input_name', 'NPK Fertilizer')
        ->assertJsonPath('data.items.1.input_name', 'Hybrid Maize Seed');

    expect(PackageItem::count())->toBe(2);
});

it('requires at least one item', function () {
    $season = seedSeason();
    actingAs(packageActor('admin'), 'sanctum')
        ->postJson('/api/v1/packages', packagePayload($season->id, ['items' => []]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['items']);
});

it('validates package type', function () {
    $season = seedSeason();
    actingAs(packageActor('admin'), 'sanctum')
        ->postJson('/api/v1/packages', packagePayload($season->id, ['type' => 'INVALID']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['type']);
});

it('replaces items on update', function () {
    $season = seedSeason();
    $admin = packageActor('admin');
    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/packages', packagePayload($season->id))
        ->json('data');

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/packages/{$created['id']}", packagePayload($season->id, [
            'name' => 'Maize Starter v2',
            'items' => [['input_name' => 'Urea', 'unit' => 'kg', 'quantity' => 25]],
        ]))
        ->assertOk()
        ->assertJsonPath('data.name', 'Maize Starter v2')
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.input_name', 'Urea');

    expect(PackageItem::count())->toBe(1);
});

it('cascades item deletion when the package is deleted', function () {
    $season = seedSeason();
    $admin = packageActor('admin');
    $created = actingAs($admin, 'sanctum')->postJson('/api/v1/packages', packagePayload($season->id))->json('data');

    actingAs($admin, 'sanctum')->deleteJson("/api/v1/packages/{$created['id']}")->assertNoContent();

    expect(Package::find($created['id']))->toBeNull();
    expect(PackageItem::count())->toBe(0);
});

it('lets officers and M&E read packages (oversight) but not modify them', function () {
    $season = seedSeason();
    foreach (['officer', 'mne'] as $role) {
        actingAs(packageActor($role), 'sanctum')->getJson('/api/v1/packages')->assertOk();
        actingAs(packageActor($role), 'sanctum')
            ->postJson('/api/v1/packages', packagePayload($season->id))
            ->assertForbidden();
    }
});

it('forbids dealers from listing packages (no packages.view)', function () {
    actingAs(packageActor('dealer'), 'sanctum')->getJson('/api/v1/packages')->assertForbidden();
});

it('rejects unauthenticated package access', function () {
    getJson('/api/v1/packages')->assertUnauthorized();
});
