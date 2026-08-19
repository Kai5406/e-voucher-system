<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
});

it('lets a user update their own profile', function () {
    $user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com']);
    $user->assignRole('officer');

    actingAs($user, 'sanctum')
        ->patchJson('/api/v1/auth/profile', [
            'name' => 'New Name',
            'email' => 'new@example.com',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name')
        ->assertJsonPath('data.email', 'new@example.com');

    $fresh = $user->fresh();
    expect($fresh->name)->toBe('New Name');
    expect($fresh->email)->toBe('new@example.com');
});

it('refuses a profile update when the email is taken by another user', function () {
    $otherUser = User::factory()->create(['email' => 'taken@example.com']);
    $user = User::factory()->create();
    $user->assignRole('officer');

    actingAs($user, 'sanctum')
        ->patchJson('/api/v1/auth/profile', [
            'name' => $user->name,
            'email' => 'taken@example.com',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    expect($otherUser->fresh()->email)->toBe('taken@example.com');
});

it('lets a user change their own password with the correct current password', function () {
    $user = User::factory()->create(['password' => 'oldpassword']);
    $user->assignRole('officer');

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'oldpassword',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])
        ->assertOk();

    expect(Hash::check('newpassword1', $user->fresh()->password))->toBeTrue();
});

it('refuses a password change when the current password is wrong', function () {
    $user = User::factory()->create(['password' => 'oldpassword']);
    $user->assignRole('officer');

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'WRONG',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['current_password']);

    expect(Hash::check('oldpassword', $user->fresh()->password))->toBeTrue();
});

it('refuses a password change when the new password is the same as the current', function () {
    $user = User::factory()->create(['password' => 'samepass123']);
    $user->assignRole('officer');

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'samepass123',
            'password' => 'samepass123',
            'password_confirmation' => 'samepass123',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password']);
});

it('refuses a password change when confirmation does not match', function () {
    $user = User::factory()->create(['password' => 'oldpassword']);
    $user->assignRole('officer');

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'oldpassword',
            'password' => 'newpassword1',
            'password_confirmation' => 'different',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password']);
});

it('rejects unauthenticated profile access', function () {
    patchJson('/api/v1/auth/profile', [])->assertUnauthorized();
    postJson('/api/v1/auth/change-password', [])->assertUnauthorized();
    getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('revokes other sessions when a user changes their own password', function () {
    $user = User::factory()->create(['password' => 'oldpassword']);
    $user->createToken('attacker-device');
    $mine = $user->createToken('my-device');

    expect($user->tokens()->count())->toBe(2);

    // Acting as the token we want to keep.
    $this->withToken($mine->plainTextToken)
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'oldpassword',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])
        ->assertOk()
        ->assertJsonPath('sessions_revoked', 1);

    // The commonest reason to change a password is that it leaked and somebody
    // is already signed in with it. Their token has to die with it — and only
    // the token doing the changing survives.
    expect($user->tokens()->count())->toBe(1)
        ->and($user->tokens()->value('name'))->toBe('my-device');
});
