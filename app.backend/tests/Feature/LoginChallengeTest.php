<?php

use App\Enums\TwoFactorChannel;
use App\Mail\TemplatedMail;
use App\Models\LoginChallenge;
use App\Models\OutboxMessage;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\LoginChallengeService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function challengeUser(array $overrides = []): User
{
    $user = User::factory()->create(array_merge([
        'email' => 'clerk@example.test',
        'phone' => '0888123456',
        'password' => 'correct-horse',
    ], $overrides));
    $user->assignRole('dealer');

    return $user;
}

/**
 * Bind a device the way the service does. `device_id` is deliberately absent
 * from the model's fillable list, so `update()` would silently no-op here.
 */
function bindDevice(User $user, string $deviceId): User
{
    $user->device_id = $deviceId;
    $user->device_bound_at = now();
    $user->save();

    return $user;
}

// ── Challenge is required on an unknown device ───────────────────────────

it('does not issue a token to a correct password from an unknown device', function () {
    Queue::fake();
    challengeUser();

    $response = postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ]);

    // The whole point: a stolen password from an attacker's handset buys
    // nothing on its own.
    $response->assertStatus(202)
        ->assertJsonPath('challenge.channel', 'SMS')
        ->assertJsonMissingPath('token');

    expect($response->json('challenge.destination'))->toBe('+265••••••456');
    expect(LoginChallenge::count())->toBe(1);
});

it('sends the code by SMS for an app login', function () {
    Queue::fake();
    challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ])->assertStatus(202);

    $queued = OutboxMessage::sole();
    expect($queued->template_code)->toBe('LOGIN_CODE')
        ->and($queued->recipient)->toBe('+265888123456')
        ->and($queued->variables)->toHaveKey('code');
});

it('queues the code by email for a web login', function () {
    Mail::fake();
    // Fake the queue so the immediate-delivery job does not run inline under
    // the sync driver — what is under test here is that the message goes into
    // the outbox at all, not how fast it leaves.
    Queue::fake();
    challengeUser();

    // No device_id — a browser. An officer at a desk has an inbox open, not
    // necessarily a handset in their pocket.
    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
    ])->assertStatus(202)->assertJsonPath('challenge.channel', 'EMAIL');

    // Queued, not sent inline: email used to be the one notification with no
    // status, no retry, and an SMTP round trip inside the login request.
    $queued = OutboxMessage::sole();
    expect($queued->channel->value)->toBe('EMAIL')
        ->and($queued->recipient)->toBe('clerk@example.test')
        ->and($queued->template_code)->toBe('LOGIN_CODE');

    Mail::assertNothingSent();
});

it('delivers a queued email code when the outbox runs', function () {
    Mail::fake();
    challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
    ])->assertStatus(202);

    artisan('outbox:process')->assertSuccessful();

    Mail::assertSent(TemplatedMail::class, fn (TemplatedMail $mail) => $mail->hasTo('clerk@example.test'));
    expect(OutboxMessage::sole()->state->value)->toBe('SENT');
});

it('falls back to email when an app login has no phone on file', function () {
    Mail::fake();
    challengeUser(['phone' => null]);

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ])->assertStatus(202)->assertJsonPath('challenge.channel', 'EMAIL');
});

// ── Completing the challenge ─────────────────────────────────────────────

it('issues a token and binds the device when the code is correct', function () {
    Queue::fake();
    $user = challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ])->assertStatus(202);

    // Re-stamp a known code rather than guessing the random one: what is under
    // test is the verify path, not the RNG.
    $challenge = LoginChallenge::sole();
    $challenge->update(['code_hash' => Hash::make('123456')]);

    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $challenge->id,
        'code' => '123456',
    ])->assertOk()->assertJsonStructure(['data' => ['id', 'email'], 'token']);

    expect($user->fresh()->device_id)->toBe('app-uuid-1')
        ->and($user->fresh()->device_bound_at)->not->toBeNull()
        ->and($challenge->fresh()->consumed_at)->not->toBeNull();
});

it('lets a bound device log in with the password alone', function () {
    Queue::fake();
    $user = challengeUser();
    bindDevice($user, 'app-uuid-1');

    // A dealer at a rural till must not need a working signal every morning
    // just to open the shop.
    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ])->assertOk()->assertJsonStructure(['token']);

    expect(LoginChallenge::count())->toBe(0);
    expect(OutboxMessage::count())->toBe(0);
});

it('rejects a wrong code without issuing a token', function () {
    Queue::fake();
    $user = challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ]);

    $challenge = LoginChallenge::sole();
    $challenge->update(['code_hash' => Hash::make('123456')]);

    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $challenge->id,
        'code' => '999999',
    ])->assertStatus(422);

    expect($user->fresh()->device_id)->toBeNull()
        ->and($challenge->fresh()->attempts)->toBe(1);
});

it('kills the challenge after too many wrong codes', function () {
    Queue::fake();
    challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ]);

    $challenge = LoginChallenge::sole();
    $challenge->update(['code_hash' => Hash::make('123456')]);

    foreach (range(1, LoginChallenge::MAX_ATTEMPTS) as $ignored) {
        postJson('/api/v1/auth/login/verify', ['challenge_id' => $challenge->id, 'code' => '000000'])
            ->assertStatus(422);
    }

    // Six digits is a million combinations — without a hard stop, an attacker
    // holding the password just needs volume.
    postJson('/api/v1/auth/login/verify', ['challenge_id' => $challenge->id, 'code' => '123456'])
        ->assertStatus(422);

    expect($challenge->fresh()->consumed_at)->toBeNull();
});

it('rejects an expired code', function () {
    Queue::fake();
    challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ]);

    $challenge = LoginChallenge::sole();
    $challenge->update([
        'code_hash' => Hash::make('123456'),
        'expires_at' => now()->subMinute(),
    ]);

    postJson('/api/v1/auth/login/verify', ['challenge_id' => $challenge->id, 'code' => '123456'])
        ->assertStatus(422);
});

it('refuses to reuse a consumed challenge', function () {
    Queue::fake();
    challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ]);

    $challenge = LoginChallenge::sole();
    $challenge->update(['code_hash' => Hash::make('123456')]);

    postJson('/api/v1/auth/login/verify', ['challenge_id' => $challenge->id, 'code' => '123456'])->assertOk();
    postJson('/api/v1/auth/login/verify', ['challenge_id' => $challenge->id, 'code' => '123456'])->assertStatus(422);
});

// ── Device ownership ─────────────────────────────────────────────────────

it('refuses a device already bound to another user, before sending a code', function () {
    Queue::fake();
    Mail::fake();

    $other = challengeUser(['email' => 'other@example.test']);
    bindDevice($other, 'shared-handset');

    challengeUser();

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'shared-handset',
    ])->assertStatus(422)->assertJsonValidationErrors('device_id');

    // No code goes out: sending one would confirm to the holder of the handset
    // that they had guessed a valid password.
    expect(LoginChallenge::count())->toBe(0);
    expect(OutboxMessage::count())->toBe(0);
    Mail::assertNothingSent();
});

it('challenges again when a bound user presents a different device', function () {
    Queue::fake();
    $user = challengeUser();
    bindDevice($user, 'old-phone');

    // A reinstall or a replacement handset looks exactly like an attacker's
    // phone from here, so both get challenged.
    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'new-phone',
    ])->assertStatus(202);

    expect($user->fresh()->device_id)->toBe('old-phone');
});

it('still refuses a wrong password from a bound device', function () {
    $user = challengeUser();
    bindDevice($user, 'app-uuid-1');

    postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'wrong',
        'device_id' => 'app-uuid-1',
    ])->assertStatus(422);
});

// ── Administrative release ───────────────────────────────────────────────

it('lets a permitted user release a bound device and kills its sessions', function () {
    $user = challengeUser();
    bindDevice($user, 'lost-phone');
    $user->createToken('api');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    actingAs($admin, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/release-device", ['reason' => 'Handset stolen at market'])
        ->assertOk();

    // The commonest reason to release is a stolen phone — leaving its token
    // live would defeat the point.
    expect($user->fresh()->device_id)->toBeNull()
        ->and($user->fresh()->device_bound_at)->toBeNull()
        ->and($user->tokens()->count())->toBe(0);
});

it('denies device release to a role without the permission', function () {
    $user = challengeUser();
    bindDevice($user, 'lost-phone');

    $mne = User::factory()->create();
    $mne->assignRole('mne');

    actingAs($mne, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/release-device")
        ->assertForbidden();
});

// ── Resend ───────────────────────────────────────────────────────────────

it('refuses to resend inside the cooldown window', function () {
    Queue::fake();
    challengeUser();

    $challengeId = postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ])->json('challenge.id');

    // Without a cooldown the resend button is a way to bill our own SMS
    // account and flood someone's handset.
    postJson('/api/v1/auth/login/resend', ['challenge_id' => $challengeId])
        ->assertStatus(422);
});

it('resends after the cooldown without resetting the attempt budget', function () {
    Queue::fake();
    challengeUser();

    $challengeId = postJson('/api/v1/auth/login', [
        'email' => 'clerk@example.test',
        'password' => 'correct-horse',
        'device_id' => 'app-uuid-1',
    ])->json('challenge.id');

    $challenge = LoginChallenge::find($challengeId);
    // Written through the query builder: an Eloquent update() would refresh
    // updated_at, which is the exact column the cooldown is read from.
    LoginChallenge::whereKey($challenge->id)->update([
        'attempts' => 2,
        'updated_at' => now()->subSeconds(LoginChallengeService::RESEND_COOLDOWN_SECONDS + 5),
    ]);

    postJson('/api/v1/auth/login/resend', ['challenge_id' => $challengeId])->assertStatus(202);

    // Resending must not hand back a fresh brute-force budget.
    expect($challenge->fresh()->attempts)->toBe(2);
});

// ── Masking ──────────────────────────────────────────────────────────────

it('masks the destination so the response is not an enumeration oracle', function () {
    expect(TwoFactorChannel::SMS->mask('+265888123456'))->toBe('+265••••••456')
        ->and(TwoFactorChannel::EMAIL->mask('clerk@example.test'))->toBe('c••••@example.test');
});
