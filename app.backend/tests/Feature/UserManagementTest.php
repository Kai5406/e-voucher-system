<?php

use App\Models\Role;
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

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('lets an admin list users', function () {
    actingAs(userWithRole('admin'), 'sanctum')
        ->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'email', 'role', 'roles']]]);
});

it('lets an admin create a user with one role', function () {
    $response = actingAs(userWithRole('admin'), 'sanctum')->postJson('/api/v1/users', [
        'name' => 'Jane Officer',
        'email' => 'jane@example.com',
        'password' => 'secret123',
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.role', 'officer')
        ->assertJsonPath('data.roles', ['officer'])
        ->assertJsonPath('data.user_type', User::TYPE_INTERNAL);
    expect($response->json('data.id'))->toMatch('/^[0-9a-f-]{36}$/i');

    $created = User::where('email', 'jane@example.com')->first();
    expect($created)->not->toBeNull();
    expect($created->hasRole('officer'))->toBeTrue();
    expect($created->user_type)->toBe(User::TYPE_INTERNAL);
});

it('lets an admin create a user with multiple roles', function () {
    $response = actingAs(userWithRole('admin'), 'sanctum')->postJson('/api/v1/users', [
        'name' => 'Multi Role',
        'email' => 'multi@example.com',
        'password' => 'secret123',
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer', 'mne'],
    ]);

    $response->assertCreated();
    $roles = $response->json('data.roles');
    expect($roles)->toHaveCount(2)
        ->and($roles)->toContain('officer')
        ->and($roles)->toContain('mne');

    $created = User::where('email', 'multi@example.com')->first();
    expect($created->hasRole('officer'))->toBeTrue();
    expect($created->hasRole('mne'))->toBeTrue();
});

it('validates user creation', function () {
    actingAs(userWithRole('admin'), 'sanctum')
        ->postJson('/api/v1/users', ['name' => '', 'email' => 'not-an-email', 'roles' => ['ghost']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'email', 'password', 'user_type', 'roles.0']);
});

it('requires at least one role', function () {
    actingAs(userWithRole('admin'), 'sanctum')
        ->postJson('/api/v1/users', [
            'name' => 'Roleless',
            'email' => 'noroles@example.com',
            'password' => 'secret123',
            'user_type' => User::TYPE_INTERNAL,
            'roles' => [],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['roles']);
});

it('rejects an unknown user_type', function () {
    actingAs(userWithRole('admin'), 'sanctum')
        ->postJson('/api/v1/users', [
            'name' => 'Ghost',
            'email' => 'ghost@example.com',
            'password' => 'secret123',
            'user_type' => 'WIZARD',
            'roles' => ['officer'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['user_type']);
});

it('lets an admin update a user and change its roles + user_type', function () {
    $user = userWithRole('officer');
    expect($user->user_type)->toBe(User::TYPE_INTERNAL);

    actingAs(userWithRole('admin'), 'sanctum')
        ->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Updated Name',
            'email' => $user->email,
            'user_type' => User::TYPE_DEALER,
            'roles' => ['dealer'],
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Name')
        ->assertJsonPath('data.user_type', User::TYPE_DEALER);

    $fresh = $user->fresh();
    expect($fresh->hasRole('dealer'))->toBeTrue();
    expect($fresh->user_type)->toBe(User::TYPE_DEALER);
});

it('lets an admin delete a user', function () {
    $user = userWithRole('officer');

    actingAs(userWithRole('admin'), 'sanctum')
        ->deleteJson("/api/v1/users/{$user->id}")
        ->assertNoContent();

    expect(User::find($user->id))->toBeNull();
});

it('forbids non-admins from managing users', function () {
    actingAs(userWithRole('officer'), 'sanctum')->getJson('/api/v1/users')->assertForbidden();
    actingAs(userWithRole('officer'), 'sanctum')->postJson('/api/v1/users', [])->assertForbidden();
});

it('rejects unauthenticated access', function () {
    getJson('/api/v1/users')->assertUnauthorized();
});

it('filters users by ability via ?permission= (covers any role with that grant + the super-role)', function () {
    // Three users in the system:
    //   - a `dealer` who holds redemptions.create through their role
    //   - an `admin` who implicitly holds every ability via Gate::before
    //   - an `officer` who does NOT hold redemptions.create
    $dealer = userWithRole('dealer');
    $admin = userWithRole('admin');
    userWithRole('officer'); // should be excluded

    // Custom role with redemptions.create — proves we're not just matching
    // the literal "dealer" role name like the old frontend filter did.
    Role::firstOrCreate(['name' => 'field-agent', 'guard_name' => 'web'])
        ->givePermissionTo('redemptions.create');
    $custom = User::factory()->create();
    $custom->assignRole('field-agent');

    $ids = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/users?all=1&permission=redemptions.create')
        ->assertOk()
        ->json('data.*.id');

    expect($ids)->toContain($dealer->id)
        ->toContain($admin->id)
        ->toContain($custom->id);
    expect(count($ids))->toBe(3);
});
