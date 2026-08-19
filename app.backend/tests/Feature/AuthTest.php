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

it('challenges an unrecognised device instead of issuing a token', function () {
    makeAdmin();

    // A correct password from a device we have never seen buys a challenge,
    // not a session — the point of the second factor.
    postJson('/api/v1/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])
        ->assertStatus(202)
        ->assertJsonStructure(['challenge' => ['id', 'channel', 'destination', 'expires_at']])
        ->assertJsonMissingPath('token');
});

it('stops accepting a token once it has expired', function () {
    $admin = makeAdmin();
    $token = signIn($admin);

    // Left unbounded, a token on a handset lost in the field stays a working
    // credential forever. (Only one request per test: the request guard caches
    // the user it resolved, so a second call in the same test would be answered
    // from that cache rather than re-checking the token.)
    $this->travel(config('sanctum.expiration') + 1)->minutes();

    getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"])
        ->assertStatus(401);
});

it('still accepts a token that has not reached its expiry', function () {
    $admin = makeAdmin();
    $token = signIn($admin);

    $this->travel(config('sanctum.expiration') - 60)->minutes();

    getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"])->assertOk();
});

it('issues a uuid-keyed token and returns the role once the challenge is passed', function () {
    $admin = makeAdmin();

    $token = signIn($admin);

    $response = getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"]);

    $response->assertOk()
        ->assertJsonPath('data.email', 'admin@example.com')
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'roles', 'role']]);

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

    $token = signIn(User::where('email', 'admin@example.com')->sole());

    getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin');

    expect(PersonalAccessToken::count())->toBe(1);

    postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer {$token}"])
        ->assertOk();

    // Logout revokes the token: its row is removed from the database.
    expect(PersonalAccessToken::count())->toBe(0);
});
