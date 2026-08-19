<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangePasswordRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\ResendLoginChallengeRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Requests\Api\V1\VerifyLoginChallengeRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditEvent;
use App\Models\LoginChallenge;
use App\Models\User;
use App\Services\Auditor;
use App\Services\Auth\DeviceBindingService;
use App\Services\Auth\LoginChallengeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly DeviceBindingService $devices,
        private readonly LoginChallengeService $challenges,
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

        return $this->challengeResponse($this->challenges->issue($user, $deviceId));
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
        return response()->json([
            'message' => 'Verification required. We sent a code to your '
                .strtolower($challenge->channel->label()).'.',
            'challenge' => [
                'id' => $challenge->id,
                'channel' => $challenge->channel->value,
                'destination' => $challenge->channel->mask($challenge->destination),
                'expires_at' => $challenge->expires_at,
                'attempts_remaining' => LoginChallenge::MAX_ATTEMPTS - $challenge->attempts,
                'resend_after_seconds' => LoginChallengeService::RESEND_COOLDOWN_SECONDS,
            ],
        ], 202);
    }
}
