<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TwoFactorChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangePasswordRequest;
use App\Http\Requests\Api\V1\ConfirmTotpRequest;
use App\Http\Requests\Api\V1\DisableTotpRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\ResendLoginChallengeRequest;
use App\Http\Requests\Api\V1\SwitchChallengeChannelRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Requests\Api\V1\VerifyLoginChallengeRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditEvent;
use App\Models\LoginChallenge;
use App\Models\User;
use App\Services\Auditor;
use App\Services\Auth\DeviceBindingService;
use App\Services\Auth\LoginChallengeService;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorChannels;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly DeviceBindingService $devices,
        private readonly LoginChallengeService $challenges,
        private readonly TwoFactorChannels $twoFactor,
        private readonly TotpService $totp,
    ) {}

    /**
     * Authenticate a user.
     *
     * A correct password is not sufficient on its own. When the login comes
     * from a device we do not recognise — a first login, a reinstall, or
     * somebody else's handset — this returns 202 with a challenge instead of a
     * token, and the caller must complete {@see verifyChallenge()}. A login
     * from an already-bound device returns the token directly, so a dealer with
     * a bound handset is not held hostage to network coverage every morning.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $email = (string) $request->validated('email');
        $deviceId = $request->validated('device_id');
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            // Failed-login audit: the actor is unknown (no auth yet) but we
            // capture the attempted email so an investigator can see who was
            // targeted. `subject` carries the matched user when one existed,
            // otherwise null. `meta.error` follows the convention used by
            // every failure event so the UI can render a single "Failure
            // reason" surface without knowing the action's shape.
            Auditor::log(
                action: 'auth.login_failed',
                subject: $user,
                meta: [
                    'email' => $email,
                    'error' => $user
                        ? 'Password did not match.'
                        : 'No account exists for this email.',
                ],
                actor: $user,
                outcome: AuditEvent::OUTCOME_FAILURE,
            );

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // Throws when the device belongs to somebody else — before any code is
        // sent, so a rejected device never reveals that the password was right.
        $outcome = $this->devices->assess($user, $deviceId);

        if ($outcome === DeviceBindingService::OUTCOME_RECOGNISED) {
            return $this->issueToken($user, $email, 'device_recognised');
        }

        // The demonstration switch. Off by default and documented in
        // config/auth.php: with no second factor a correct password alone
        // both signs in AND claims the device, because the code is normally
        // what authorises the binding. Audited with its own `via` value so
        // the trail says which sign-ins happened without one.
        if (config('auth.require_second_factor') !== true) {
            if (filled($deviceId)) {
                $this->devices->bind($user, $deviceId);
            }

            return $this->issueToken($user, $email, 'second_factor_disabled');
        }

        return $this->challengeResponse($this->challenges->issue($user, $deviceId));
    }

    /**
     * Answer the same challenge a different way.
     *
     * Somebody who picked email and then remembered the inbox is on the
     * laptop they left at home should not have to type their password again
     * to switch to their authenticator app. The old challenge is consumed and
     * a new one issued on the chosen channel, which also means the attempt
     * budget starts fresh — acceptable, because switching requires having
     * already proved the password in this flow.
     */
    public function switchChannel(SwitchChallengeChannelRequest $request): JsonResponse
    {
        $challenge = LoginChallenge::with('user')->find($request->validated('challenge_id'));

        if ($challenge === null || ! $challenge->isPending()) {
            throw ValidationException::withMessages([
                'challenge_id' => 'This verification has expired. Sign in again.',
            ]);
        }

        $channel = TwoFactorChannel::from((string) $request->validated('channel'));
        $user = $challenge->user;

        if (! $this->twoFactor->isAvailable($user, $channel, $challenge->device_id)) {
            throw ValidationException::withMessages([
                'channel' => 'That way of verifying is not set up on this account.',
            ]);
        }

        return $this->challengeResponse(
            $this->challenges->issue($user, $challenge->device_id, $channel),
        );
    }

    /**
     * Step one of enrolling an authenticator app: hand back a secret.
     *
     * Refused outright when one is already confirmed. Otherwise "show me the
     * QR code again" would mint a new secret and silently break the app the
     * user is already relying on — and, worse, would be a way for somebody
     * with a borrowed session to replace a second factor they cannot read.
     */
    public function startTotpEnrolment(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($this->totp->isEnabled($user)) {
            throw ValidationException::withMessages([
                'totp' => 'An authenticator app is already set up for this account. '
                    .'Turn it off first if you want to use a different phone.',
            ]);
        }

        $secret = $this->totp->beginEnrolment($user);

        return response()->json([
            'provisioning_uri' => $this->totp->provisioningUri($user, $secret),
            // Beside the QR code, always. A phone with a broken camera or no
            // camera permission is ordinary, and without this those people
            // cannot enrol at all.
            'manual_key' => $this->totp->readableSecret($secret),
        ]);
    }

    /**
     * Step two: prove the app works, and get the recovery codes.
     *
     * The codes are returned exactly once. They are a way past the second
     * factor, so they are not retrievable afterwards — only replaceable.
     */
    public function confirmTotpEnrolment(ConfirmTotpRequest $request): JsonResponse
    {
        $user = $request->user();
        $codes = $this->totp->confirmEnrolment($user, (string) $request->validated('code'));

        if ($codes === null) {
            throw ValidationException::withMessages([
                'code' => 'That code did not match. Check your phone\'s clock is correct, '
                    .'then type the code showing now.',
            ]);
        }

        return response()->json([
            'message' => 'Your authenticator app is now set up.',
            'recovery_codes' => $codes,
        ]);
    }

    /**
     * Turn the authenticator off. Requires the password, because an attacker
     * on a borrowed session removing a second factor is precisely the thing
     * the second factor is there to stop.
     */
    public function disableTotp(DisableTotpRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('password'), $user->password)) {
            Auditor::log(
                action: 'auth.totp_disable_failed',
                subject: $user,
                meta: ['error' => 'Password did not match.'],
                actor: $user,
                outcome: AuditEvent::OUTCOME_FAILURE,
                module: 'auth',
            );

            throw ValidationException::withMessages([
                'password' => 'Password is incorrect.',
            ]);
        }

        $this->totp->disable($user);

        return response()->json(['message' => 'Authenticator app turned off.']);
    }

    /**
     * Replace the recovery codes, invalidating the old set.
     */
    public function regenerateRecoveryCodes(DisableTotpRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password is incorrect.',
            ]);
        }

        return response()->json([
            'recovery_codes' => $this->totp->regenerateRecoveryCodes($user),
        ]);
    }

    /**
     * What second factors this account has, and what this installation can
     * actually deliver.
     *
     * The console needs both halves to render an honest settings page: it
     * must not offer "send me an email" on a deployment with no mail
     * transport, and it must be able to say WHY the option is missing rather
     * than silently hiding it.
     */
    public function twoFactorStatus(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'authenticator' => [
                'enabled' => $this->totp->isEnabled($user),
                'confirmed_at' => $user->totp_confirmed_at,
                'recovery_codes_remaining' => $this->totp->recoveryCodesRemaining($user),
            ],
            'email' => [
                'configured' => $this->twoFactor->emailConfigured(),
                'usable' => $this->twoFactor->emailUsableFor($user),
            ],
            'sms' => [
                'configured' => $this->twoFactor->smsConfigured(),
                'usable' => $this->twoFactor->smsUsableFor($user),
            ],
            'available' => array_map(
                fn (TwoFactorChannel $c) => $c->value,
                $this->twoFactor->availableFor($user),
            ),
        ]);
    }

    /**
     * Complete a login by answering the one-time code.
     *
     * On success this both binds the device (when one was presented) and issues
     * the token — the binding is the thing the code authorises, so the two
     * cannot be separated.
     */
    public function verifyChallenge(VerifyLoginChallengeRequest $request): JsonResponse
    {
        $challenge = LoginChallenge::with('user')->find($request->validated('challenge_id'));

        if ($challenge === null) {
            // Same wording as a bad code: an unknown-vs-wrong distinction tells
            // someone probing the endpoint which challenge IDs are real.
            throw ValidationException::withMessages([
                'code' => 'That code is not valid. Check the code and try again, or request a new one.',
            ]);
        }

        $this->challenges->verify($challenge, (string) $request->validated('code'));

        $user = $challenge->user;

        if (filled($challenge->device_id)) {
            $this->devices->bind($user, $challenge->device_id);
        }

        return $this->issueToken($user, $user->email, 'challenge_passed');
    }

    /**
     * Send a fresh code for a challenge already in flight.
     */
    public function resendChallenge(ResendLoginChallengeRequest $request): JsonResponse
    {
        $challenge = LoginChallenge::with('user')->find($request->validated('challenge_id'));

        if ($challenge === null) {
            throw ValidationException::withMessages([
                'challenge_id' => 'This verification has expired. Sign in again to get a new code.',
            ]);
        }

        return $this->challengeResponse($this->challenges->resend($challenge));
    }

    /**
     * Return the currently authenticated user.
     */
    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }

    /**
     * The handset sets the officer's working district, once.
     *
     * Only while it is empty. After that the office changes it on the web
     * console, and the handset follows on its next refresh. Sending the
     * district already held is a no-op, so a retry after a lost reply is safe.
     */
    public function claimWorkingDistrict(Request $request): UserResource|JsonResponse
    {
        $data = $request->validate([
            'district_id' => ['required', 'uuid', Rule::exists('districts', 'id')],
        ]);

        $user = $request->user();

        if ($user->working_district_id !== null && $user->working_district_id !== $data['district_id']) {
            return response()->json([
                'message' => 'Your district is set by the office. Ask them to change it on the web console.',
                'working_district_id' => $user->working_district_id,
            ], 409);
        }

        if ($user->working_district_id === null) {
            $user->forceFill(['working_district_id' => $data['district_id']])->save();
            Auditor::log('user.working_district_claimed', $user, ['district_id' => $data['district_id']], $user);
        }

        return UserResource::make($user->fresh());
    }

    /**
     * Revoke the access token used for the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        Auditor::log('auth.logout', $user, [], $user);
        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /**
     * Update the authenticated user's profile (name + email).
     */
    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        Auditor::track($user);
        $user->fill($request->validated());
        $user->save();

        Auditor::logChange('auth.profile_updated', $user);

        return UserResource::make($user->fresh());
    }

    /**
     * Change the authenticated user's password. Requires `current_password`
     * to confirm intent and `password_confirmation` to confirm the new one.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('current_password'), $user->password)) {
            Auditor::log(
                action: 'auth.password_change_failed',
                subject: $user,
                meta: ['error' => 'Current password is incorrect.'],
                actor: $user,
                outcome: AuditEvent::OUTCOME_FAILURE,
            );

            throw ValidationException::withMessages([
                'current_password' => 'Current password is incorrect.',
            ]);
        }

        $user->password = $request->validated('password');
        $user->save();

        // Every other session dies with the old password.
        //
        // The commonest reason to change a password is that it leaked, and
        // whoever used it is already signed in. Leaving their token alive makes
        // the change cosmetic. The current token survives so the person doing
        // the right thing is not logged out for it.
        $current = $user->currentAccessToken();
        $revoked = $user->tokens()
            ->when($current, fn ($q) => $q->whereKeyNot($current->getKey()))
            ->delete();

        // The diff-based helper would mask the value; we want the *fact* of a
        // password change logged without the value itself.
        Auditor::log('auth.password_changed', $user, ['sessions_revoked' => $revoked]);

        return response()->json([
            'message' => 'Password updated.',
            'sessions_revoked' => $revoked,
        ]);
    }

    /**
     * Mint the access token and audit the completed sign-in.
     */
    private function issueToken(User $user, string $email, string $via): JsonResponse
    {
        $token = $user->createToken('api');

        // A person in one office works there. A person in two chooses after
        // signing in; until then the token has no office and opens nothing.
        $offices = $user->tenants()->pluck('tenants.id');
        if ($offices->count() === 1) {
            $token->accessToken->forceFill(['tenant_id' => $offices->first()])->save();
            // So the reply carries this office's roles and permissions.
            Tenancy::set($offices->first());
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }

        // Log AFTER the token exists so `currentAccessToken` is set on the
        // user and `session_id` lands as `tok:<id>` — investigators can then
        // group every later action in this session.
        $user->withAccessToken($token->accessToken);
        Auditor::log('auth.login_succeeded', $user, ['email' => $email, 'via' => $via], $user);

        return UserResource::make($user)
            ->additional(['token' => $token->plainTextToken])
            ->response();
    }

    /**
     * 202 with everything the client needs to render the code screen — and
     * nothing it could use to act as though it were signed in.
     */
    private function challengeResponse(LoginChallenge $challenge): JsonResponse
    {
        $user = $challenge->user;
        $masked = filled($challenge->destination)
            ? $challenge->channel->mask($challenge->destination)
            : null;

        return response()->json([
            'message' => $challenge->channel->instruction($masked),
            'challenge' => [
                'id' => $challenge->id,
                'channel' => $challenge->channel->value,
                'destination' => $masked ?? $challenge->channel->mask(''),
                'expires_at' => $challenge->expires_at,
                'attempts_remaining' => LoginChallenge::MAX_ATTEMPTS - $challenge->attempts,
                // An authenticator app makes its own new code every thirty
                // seconds, so there is nothing to resend and no cooldown to
                // wait out. Null rather than 0, so a client cannot read it as
                // "you may resend immediately".
                'resend_after_seconds' => $challenge->channel->delivers()
                    ? LoginChallengeService::RESEND_COOLDOWN_SECONDS
                    : null,
                'can_resend' => $challenge->channel->delivers(),
                // What else this person could use instead, so the console can
                // offer the switch without a second round trip.
                'available_channels' => array_map(
                    fn (TwoFactorChannel $c) => [
                        'channel' => $c->value,
                        'label' => $c->label(),
                    ],
                    $this->twoFactor->availableFor($user, $challenge->device_id),
                ),
                // True when nothing is properly configured and the code was
                // only written to a log. Said out loud rather than hidden:
                // the alternative is an operator who believes this
                // deployment has two-factor authentication when it does not.
                'delivery_is_logged' => $this->twoFactor->fallbackIsLogged(
                    $user,
                    $challenge->device_id,
                ),
            ],
        ], 202);
    }
}
