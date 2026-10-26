<?php

use App\Enums\TwoFactorChannel;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorChannels;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Several of these tests configure a real mail transport, because that is
    // the condition under which email becomes an offered channel. Faking the
    // mailer keeps them from actually opening an SMTP socket to nowhere.
    Mail::fake();

    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function totpUser(array $overrides = []): User
{
    $user = User::factory()->create(array_merge([
        'email' => 'officer@example.test',
        'phone' => '0888123456',
        'password' => 'correct-horse',
    ], $overrides));
    $user->assignRole('officer');

    return $user;
}

/** Enrol and confirm, the way a user would, and return the secret. */
function enrolAuthenticator(User $user): string
{
    $totp = app(TotpService::class);
    $secret = $totp->beginEnrolment($user);
    $totp->confirmEnrolment($user->refresh(), app(Google2FA::class)->getCurrentOtp($secret));

    return $secret;
}

/* ───────────────────────── what is on offer ─────────────────────────── */

it('offers no delivered channel when neither SMS nor email is configured', function () {
    // The state a fresh deployment is in: both drivers write to a file.
    config()->set('sms.gateway', 'log');
    config()->set('mail.default', 'log');

    $user = totpUser();
    $channels = app(TwoFactorChannels::class);

    expect($channels->availableFor($user))->toBe([])
        ->and($channels->fallbackIsLogged($user))->toBeTrue();
});

it('offers email once a real mail transport is configured', function () {
    config()->set('mail.default', 'smtp');
    config()->set('sms.gateway', 'log');

    $user = totpUser();

    expect(app(TwoFactorChannels::class)->availableFor($user))
        ->toBe([TwoFactorChannel::EMAIL]);
});

it('does not offer SMS to an account with no usable phone number', function () {
    config()->set('sms.gateway', 'africastalking');
    config()->set('sms.enabled', true);
    config()->set('mail.default', 'log');

    $user = totpUser(['phone' => null]);

    expect(app(TwoFactorChannels::class)->availableFor($user))->toBe([]);
});

it('offers the authenticator even when nothing else is configured', function () {
    config()->set('sms.gateway', 'log');
    config()->set('mail.default', 'log');

    $user = totpUser();
    enrolAuthenticator($user);

    $channels = app(TwoFactorChannels::class);

    expect($channels->availableFor($user->refresh()))->toBe([TwoFactorChannel::TOTP])
        ->and($channels->fallbackIsLogged($user))->toBeFalse();
});

it('puts the authenticator first when every channel is available', function () {
    config()->set('sms.gateway', 'africastalking');
    config()->set('sms.enabled', true);
    config()->set('mail.default', 'smtp');

    $user = totpUser();
    enrolAuthenticator($user);

    expect(app(TwoFactorChannels::class)->availableFor($user->refresh())[0])
        ->toBe(TwoFactorChannel::TOTP);
});

/* ───────────────────────────── enrolment ────────────────────────────── */

it('hands back a provisioning URI and a key that can be typed by hand', function () {
    $user = totpUser();

    $response = actingAs($user)->postJson('/api/v1/auth/two-factor/authenticator')
        ->assertOk()
        ->json();

    expect($response['provisioning_uri'])->toStartWith('otpauth://totp/')
        // The manual key exists for a phone with a broken camera. Without it
        // those people cannot enrol at all.
        ->and($response['manual_key'])->toContain(' ');
});

it('does not become a second factor until a code is typed back', function () {
    $user = totpUser();

    app(TotpService::class)->beginEnrolment($user);

    // A secret exists, but an interrupted setup must not lock the account.
    expect(app(TotpService::class)->isEnabled($user->refresh()))->toBeFalse();
});

it('issues recovery codes once the app is proved to work', function () {
    $user = totpUser();
    $secret = app(TotpService::class)->beginEnrolment($user);

    $codes = actingAs($user->refresh())
        ->postJson('/api/v1/auth/two-factor/authenticator/confirm', [
            'code' => app(Google2FA::class)->getCurrentOtp($secret),
        ])
        ->assertOk()
        ->json('recovery_codes');

    expect($codes)->toHaveCount(TotpService::RECOVERY_CODE_COUNT)
        ->and(app(TotpService::class)->isEnabled($user->refresh()))->toBeTrue();
});

it('refuses a wrong code at enrolment and stays off', function () {
    $user = totpUser();
    app(TotpService::class)->beginEnrolment($user);

    actingAs($user->refresh())
        ->postJson('/api/v1/auth/two-factor/authenticator/confirm', ['code' => '000000'])
        ->assertStatus(422);

    expect(app(TotpService::class)->isEnabled($user->refresh()))->toBeFalse();
});

it('will not mint a new secret over a working one', function () {
    $user = totpUser();
    $secret = enrolAuthenticator($user);

    // Otherwise "show me the QR code again" silently breaks the app the user
    // is relying on, and is a way for a borrowed session to replace a second
    // factor it cannot read.
    actingAs($user->refresh())
        ->postJson('/api/v1/auth/two-factor/authenticator')
        ->assertStatus(422);

    expect($user->refresh()->totp_secret)->toBe($secret);
});

it('never exposes the secret or the recovery codes in a user response', function () {
    $user = totpUser();
    enrolAuthenticator($user);

    $body = actingAs($user->refresh())->getJson('/api/v1/auth/me')
        ->assertOk()
        ->content();

    expect($body)->not->toContain('totp_secret')
        ->and($body)->not->toContain('totp_recovery_codes');
});

/* ──────────────────────────── signing in ────────────────────────────── */

it('challenges on the authenticator and takes its code', function () {
    config()->set('mail.default', 'log');
    config()->set('sms.gateway', 'log');

    $user = totpUser();
    $secret = enrolAuthenticator($user);

    $challenge = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->assertStatus(202)->json('challenge');

    expect($challenge['channel'])->toBe('TOTP')
        // Nothing was sent, so there is nothing to resend.
        ->and($challenge['can_resend'])->toBeFalse()
        ->and($challenge['resend_after_seconds'])->toBeNull();

    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $challenge['id'],
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])->assertOk()->assertJsonStructure(['token']);
});

it('will not accept the same code twice', function () {
    $user = totpUser();
    $secret = enrolAuthenticator($user);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $first = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge.id');

    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $first,
        'code' => $code,
    ])->assertOk();

    // A TOTP code is good for the whole step, so without the replay guard a
    // code read over a shoulder works a second time inside that window.
    $second = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge.id');

    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $second,
        'code' => $code,
    ])->assertStatus(422);
});

it('lets a recovery code in exactly once', function () {
    $user = totpUser();
    app(TotpService::class)->beginEnrolment($user);
    $secret = $user->refresh()->totp_secret;
    $codes = app(TotpService::class)
        ->confirmEnrolment($user->refresh(), app(Google2FA::class)->getCurrentOtp($secret));

    $recovery = $codes[0];

    $challenge = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge.id');

    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $challenge,
        'code' => $recovery,
    ])->assertOk();

    expect(app(TotpService::class)->recoveryCodesRemaining($user->refresh()))
        ->toBe(TotpService::RECOVERY_CODE_COUNT - 1);

    $again = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge.id');

    // A recovery code that still works after use is just a weaker password
    // on the account, forever.
    postJson('/api/v1/auth/login/verify', [
        'challenge_id' => $again,
        'code' => $recovery,
    ])->assertStatus(422);
});

it('refuses to resend an authenticator challenge', function () {
    $user = totpUser();
    enrolAuthenticator($user);

    $challenge = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge.id');

    postJson('/api/v1/auth/login/resend', ['challenge_id' => $challenge])
        ->assertStatus(422);
});

/* ────────────────────────── switching channel ───────────────────────── */

it('switches to another channel the account can actually use', function () {
    config()->set('mail.default', 'smtp');
    config()->set('sms.gateway', 'log');

    $user = totpUser();
    enrolAuthenticator($user);

    $challenge = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge');

    expect($challenge['channel'])->toBe('TOTP');

    $switched = postJson('/api/v1/auth/login/channel', [
        'challenge_id' => $challenge['id'],
        'channel' => 'EMAIL',
    ])->assertStatus(202)->json('challenge');

    expect($switched['channel'])->toBe('EMAIL')
        ->and($switched['id'])->not->toBe($challenge['id']);
});

it('refuses a channel this installation cannot deliver', function () {
    config()->set('mail.default', 'log');
    config()->set('sms.gateway', 'log');

    $user = totpUser();
    enrolAuthenticator($user);

    $challenge = postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->json('challenge.id');

    // Asking for email on a deployment with no mail transport would leave
    // the person waiting for a message that was never going anywhere.
    postJson('/api/v1/auth/login/channel', [
        'challenge_id' => $challenge,
        'channel' => 'EMAIL',
    ])->assertStatus(422);
});

/* ─────────────────────────── turning it off ─────────────────────────── */

it('needs the password to turn the authenticator off', function () {
    $user = totpUser();
    enrolAuthenticator($user);

    actingAs($user->refresh())
        ->deleteJson('/api/v1/auth/two-factor/authenticator', ['password' => 'wrong'])
        ->assertStatus(422);

    expect(app(TotpService::class)->isEnabled($user->refresh()))->toBeTrue();

    actingAs($user->refresh())
        ->deleteJson('/api/v1/auth/two-factor/authenticator', ['password' => 'correct-horse'])
        ->assertOk();

    expect(app(TotpService::class)->isEnabled($user->refresh()))->toBeFalse();
});

it('reports honestly what this installation can deliver', function () {
    config()->set('mail.default', 'log');
    config()->set('sms.gateway', 'log');

    $user = totpUser();

    $status = actingAs($user)->getJson('/api/v1/auth/two-factor')
        ->assertOk()
        ->json();

    expect($status['email']['configured'])->toBeFalse()
        ->and($status['sms']['configured'])->toBeFalse()
        ->and($status['authenticator']['enabled'])->toBeFalse()
        ->and($status['available'])->toBe([]);
});

/* ───────────────────── the demonstration switch ─────────────────────── */

it('still demands a second factor by default', function () {
    $user = totpUser();

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->assertStatus(202);
});

it('signs in on the password alone when the second factor is switched off', function () {
    // The narrow case this exists for: a demonstration on a server with no
    // mail transport, no SMS credit and nobody enrolled, where the only way
    // in would otherwise be reading a code out of a log file on stage.
    config()->set('auth.require_second_factor', false);

    $user = totpUser();

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->assertOk()->assertJsonStructure(['token']);
});

it('still refuses a wrong password with the second factor switched off', function () {
    config()->set('auth.require_second_factor', false);

    $user = totpUser();

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'not-the-password',
    ])->assertStatus(422);
});

it('binds the device too, because nothing else is authorising it', function () {
    config()->set('auth.require_second_factor', false);

    $user = totpUser();

    postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
        'device_id' => 'demo-handset-1',
    ])->assertOk();

    expect($user->refresh()->device_id)->toBe('demo-handset-1');
});
