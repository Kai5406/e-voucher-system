<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangePasswordRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Auditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Authenticate a user and issue a personal access token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $email = (string) $request->validated('email');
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

        $token = $user->createToken('api');

        // Log AFTER the token exists so `currentAccessToken` is set on the
        // user and `session_id` lands as `tok:<id>` — investigators can then
        // group every later action in this session.
        $user->withAccessToken($token->accessToken);
        Auditor::log('auth.login_succeeded', $user, ['email' => $email], $user);

        return UserResource::make($user)
            ->additional(['token' => $token->plainTextToken])
            ->response();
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

        // The diff-based helper would mask the value; we want the *fact* of a
        // password change logged without the value itself.
        Auditor::log('auth.password_changed', $user);

        return response()->json(['message' => 'Password updated.']);
    }
}
