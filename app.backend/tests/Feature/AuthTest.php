<?php

use App\Models\PersonalAccessToken;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function makeAdmin(): User
{
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $user = User::factory()->create(['email' => 'admin@example.com']);
    $user->assignRole('admin');

    return $user;
}

it('issues a uuid-keyed token and returns the role on valid login', function () {
    makeAdmin();

    $response = postJson('/api/v1/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.email', 'admin@example.com')
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'roles', 'role'], 'token']);

    expect($response->json('data.id'))
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i');
});

it('rejects invalid credentials with a 422', function () {
    makeAdmin();

    postJson('/api/v1/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(422);
});

it('returns the user from /me and revokes the token on logout', function () {
    makeAdmin();

    $token = postJson('/api/v1/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->json('token');

    getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin');

    expect(PersonalAccessToken::count())->toBe(1);

    postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer {$token}"])
        ->assertOk();

    // Logout revokes the token: its row is removed from the database.
    expect(PersonalAccessToken::count())->toBe(0);
});
