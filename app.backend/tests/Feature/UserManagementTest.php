<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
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

it('lets an admin create a user with a role', function () {
    $response = actingAs(userWithRole('admin'), 'sanctum')->postJson('/api/v1/users', [
        'name' => 'Jane Officer',
        'email' => 'jane@example.com',
        'password' => 'secret123',
        'role' => 'officer',
    ]);

    $response->assertCreated()->assertJsonPath('data.role', 'officer');
    expect($response->json('data.id'))->toMatch('/^[0-9a-f-]{36}$/i');

    $created = User::where('email', 'jane@example.com')->first();
    expect($created)->not->toBeNull();
    expect($created->hasRole('officer'))->toBeTrue();
});

it('validates user creation', function () {
    actingAs(userWithRole('admin'), 'sanctum')
        ->postJson('/api/v1/users', ['name' => '', 'email' => 'not-an-email', 'role' => 'ghost'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);
});

it('lets an admin update a user and change its role', function () {
    $user = userWithRole('officer');

    actingAs(userWithRole('admin'), 'sanctum')
        ->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Updated Name',
            'email' => $user->email,
            'role' => 'mne',
        ])
        ->assertOk()
        ->assertJsonPath('data.role', 'mne')
        ->assertJsonPath('data.name', 'Updated Name');

    expect($user->fresh()->hasRole('mne'))->toBeTrue();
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
