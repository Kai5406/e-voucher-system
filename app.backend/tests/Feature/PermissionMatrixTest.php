<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
});

function permActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('syncs the catalog into the permissions table', function () {
    expect(Permission::query()->count())->toBe(0);

    $result = (new PermissionsService(new PermissionsCatalog))->sync();

    expect($result['created'])->toBeGreaterThan(0)
        ->and($result['removed'])->toBe(0)
        ->and(Permission::query()->count())->toBe($result['total']);
});

it('removes stale permissions on re-sync', function () {
    $service = new PermissionsService(new PermissionsCatalog);
    $service->sync();
    Permission::create(['name' => 'legacy.ghost', 'guard_name' => 'web']);

    $result = $service->sync();

    expect($result['removed'])->toBe(1);
    expect(Permission::where('name', 'legacy.ghost')->exists())->toBeFalse();
});

it('exposes the matrix with modules and roles to an admin', function () {
    (new PermissionsService(new PermissionsCatalog))->sync();

    $response = actingAs(permActor('admin'), 'sanctum')->getJson('/api/v1/permissions/matrix');

    $response->assertOk()
        ->assertJsonStructure(['data' => ['modules', 'roles']])
        ->assertJsonPath('data.modules.0.key', 'groups');

    $admin = collect($response->json('data.roles'))->firstWhere('name', 'admin');
    expect($admin['is_super'])->toBeTrue();
    expect(count($admin['permissions']))->toBeGreaterThan(0);
});

it('forbids non-admins from reading the matrix', function () {
    actingAs(permActor('officer'), 'sanctum')->getJson('/api/v1/permissions/matrix')->assertForbidden();
    actingAs(permActor('mne'), 'sanctum')->getJson('/api/v1/permissions/matrix')->assertForbidden();
    actingAs(permActor('dealer'), 'sanctum')->getJson('/api/v1/permissions/matrix')->assertForbidden();
});

it('lets an admin create, rename and delete a non-core role', function () {
    $admin = permActor('admin');

    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/roles', ['name' => 'reporter'])
        ->assertCreated()
        ->json('data');
    expect($created['name'])->toBe('reporter');
    expect($created['is_core'])->toBeFalse();

    actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/roles/{$created['id']}", ['name' => 'analyst'])
        ->assertOk()
        ->assertJsonPath('data.name', 'analyst');

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/roles/{$created['id']}")
        ->assertNoContent();

    expect(Role::where('id', $created['id'])->exists())->toBeFalse();
});

it('allows renaming and deleting any role except the admin super-role', function () {
    $admin = permActor('admin');
    $officer = Role::where('name', 'officer')->first();

    actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/roles/{$officer->id}", ['name' => 'extension'])
        ->assertOk()
        ->assertJsonPath('data.name', 'extension');

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/roles/{$officer->id}")
        ->assertNoContent();

    expect(Role::where('id', $officer->id)->exists())->toBeFalse();
});

it('refuses to rename or delete the admin super-role', function () {
    $admin = permActor('admin');
    $adminRole = Role::where('name', 'admin')->first();

    actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/roles/{$adminRole->id}", ['name' => 'root'])
        ->assertStatus(422);

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/roles/{$adminRole->id}")
        ->assertStatus(422);

    expect(Role::where('name', 'admin')->exists())->toBeTrue();
});

it('sets a role module level: NONE / READ / FULL', function () {
    (new PermissionsService(new PermissionsCatalog))->sync();
    $admin = permActor('admin');
    $officer = Role::where('name', 'officer')->first();

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$officer->id}/permissions/set-level", [
            'module' => 'farmers',
            'level' => 'READ',
        ])
        ->assertOk();

    expect($officer->fresh()->permissions->pluck('name')->all())->toContain('farmers.view');
    expect($officer->fresh()->permissions->pluck('name')->all())->not->toContain('farmers.update');

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$officer->id}/permissions/set-level", [
            'module' => 'farmers',
            'level' => 'FULL',
        ])
        ->assertOk();

    expect($officer->fresh()->permissions->pluck('name')->all())
        ->toContain('farmers.view')
        ->toContain('farmers.update');

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$officer->id}/permissions/set-level", [
            'module' => 'farmers',
            'level' => 'NONE',
        ])
        ->assertOk();

    expect($officer->fresh()->permissions->pluck('name')->all())
        ->not->toContain('farmers.view')
        ->not->toContain('farmers.update');
});

it('refuses to change admin role permissions (super role is immutable)', function () {
    $admin = permActor('admin');
    $adminRole = Role::where('name', 'admin')->first();

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$adminRole->id}/permissions/set-level", [
            'module' => 'farmers',
            'level' => 'NONE',
        ])
        ->assertStatus(422);
});

it('grants admin every Gate ability via the super-role short-circuit', function () {
    $admin = permActor('admin');

    expect(Gate::forUser($admin)->check('any.made.up.ability'))->toBeTrue();
});

it('rejects role names with invalid characters', function () {
    actingAs(permActor('admin'), 'sanctum')
        ->postJson('/api/v1/roles', ['name' => 'Invalid Name!'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

it('rejects unauthenticated access to permission endpoints', function () {
    getJson('/api/v1/permissions/matrix')->assertUnauthorized();
});

it('refuses to delete a role that still has users assigned', function () {
    $admin = permActor('admin');

    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/roles', ['name' => 'assignee'])
        ->assertCreated()
        ->json('data');

    // Assign the new role to a user.
    $holder = User::factory()->create();
    $holder->assignRole('assignee');

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/roles/{$created['id']}")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);

    expect(Role::where('id', $created['id'])->exists())->toBeTrue();

    // After removing the user, delete succeeds.
    $holder->removeRole('assignee');
    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/roles/{$created['id']}")
        ->assertNoContent();
});

it('reports user counts per role in the matrix payload', function () {
    (new PermissionsService(new PermissionsCatalog))->sync();
    $admin = permActor('admin');

    // Add a second officer so the count is non-trivial.
    $extra = User::factory()->create();
    $extra->assignRole('officer');

    $response = actingAs($admin, 'sanctum')->getJson('/api/v1/permissions/matrix')->assertOk();

    $byName = collect($response->json('data.roles'))->keyBy('name');
    expect($byName['officer']['users_count'])->toBe(1);
    expect($byName['admin']['users_count'])->toBe(1);
    expect($byName['dealer']['users_count'])->toBe(0);
});

it('toggles a single action permission for a role', function () {
    (new PermissionsService(new PermissionsCatalog))->sync();
    $admin = permActor('admin');
    $officer = Role::where('name', 'officer')->first();

    // Grant farmers.validate, then revoke it.
    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$officer->id}/permissions/toggle", [
            'permission' => 'farmers.validate',
            'granted' => true,
        ])
        ->assertOk();
    expect($officer->fresh()->permissions->pluck('name')->all())->toContain('farmers.validate');

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$officer->id}/permissions/toggle", [
            'permission' => 'farmers.validate',
            'granted' => false,
        ])
        ->assertOk();
    expect($officer->fresh()->permissions->pluck('name')->all())->not->toContain('farmers.validate');
});

it('refuses to toggle permissions on the admin super-role', function () {
    (new PermissionsService(new PermissionsCatalog))->sync();
    $admin = permActor('admin');
    $adminRole = Role::where('name', 'admin')->first();

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$adminRole->id}/permissions/toggle", [
            'permission' => 'farmers.validate',
            'granted' => false,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['permission']);
});

it('validates the permission name on toggle', function () {
    $admin = permActor('admin');
    $officer = Role::where('name', 'officer')->first();

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/roles/{$officer->id}/permissions/toggle", [
            'permission' => 'not.a.real.permission',
            'granted' => true,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['permission']);
});
