<?php

namespace App\Services\Auth;

use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Auditor;
use Illuminate\Validation\ValidationException;

/**
 * Binds one mobile installation to one user account.
 *
 * The device identifier is a UUID the app generates for itself on first run —
 * not a hardware value. Cloned handsets are common in this market and ship with
 * duplicate MAC addresses, which would bind two unrelated clerks to one
 * identity; an app-generated UUID cannot collide, and a reinstall simply looks
 * like a new device, which is exactly the event we want to challenge.
 *
 * Binding is trust-on-first-use: the first installation to log in successfully
 * claims the account. That is only safe because the claim itself is gated by a
 * one-time code (see {@see LoginChallengeService}) — without that, anyone with a
 * leaked password could claim the account from their own handset and lock the
 * real clerk out.
 */
class DeviceBindingService
{
    /**
     * The device presented matches the one already on the account — no
     * challenge needed, this is the clerk's own phone.
     */
    public const OUTCOME_RECOGNISED = 'RECOGNISED';

    /**
     * No device was presented at all — a browser session against the web
     * console. Still challenged, but there is no device to bind.
     */
    public const OUTCOME_NO_DEVICE = 'NO_DEVICE';

    /**
     * A device we have not seen for this account: either the first ever login,
     * or a reinstall, or someone else's handset. All three must be challenged.
     */
    public const OUTCOME_UNRECOGNISED = 'UNRECOGNISED';

    /**
     * Decide what this login attempt looks like from a device standpoint.
     *
     * Rejects outright — before any code is sent — when the device is already
     * bound to a different account. Sending an OTP there would leak that the
     * password was correct, and no legitimate flow reaches this state: a shared
     * handset means two clerks are transacting under one device identity, which
     * is precisely the fraud the binding exists to stop.
     *
     * @return self::OUTCOME_*
     */
    public function assess(User $user, ?string $deviceId): string
    {
        if (blank($deviceId)) {
            return self::OUTCOME_NO_DEVICE;
        }

        if ($user->device_id === $deviceId) {
            return self::OUTCOME_RECOGNISED;
        }

        $owner = User::query()
            ->where('device_id', $deviceId)
            ->whereKeyNot($user->getKey())
            ->first();

        if ($owner !== null) {
            Auditor::log(
                action: 'auth.device_rejected',
                subject: $user,
                meta: [
                    'error' => 'This device is already registered to another user.',
                    'device_id' => $deviceId,
                    'bound_to_user_id' => $owner->getKey(),
                    'bound_to_user_name' => $owner->name,
                ],
                actor: $user,
                outcome: AuditEvent::OUTCOME_FAILURE,
                module: 'auth',
            );

            throw ValidationException::withMessages([
                'device_id' => 'This device is already registered to another user. '
                    .'Ask an administrator to release it before signing in here.',
            ]);
        }

        return self::OUTCOME_UNRECOGNISED;
    }

    /**
     * Claim the device for this user. Called only after a challenge is passed.
     */
    public function bind(User $user, string $deviceId): void
    {
        $previous = $user->device_id;

        $user->device_id = $deviceId;
        $user->device_bound_at = now();
        $user->save();

        Auditor::log(
            action: $previous === null ? 'auth.device_bound' : 'auth.device_rebound',
            subject: $user,
            meta: array_filter([
                'device_id' => $deviceId,
                'previous_device_id' => $previous,
            ]),
            actor: $user,
            module: 'auth',
        );
    }

    /**
     * Release a user's device so a replacement handset can claim the account.
     *
     * Handsets get lost, stolen, and replaced, and without this the only way
     * back is a database edit — which is how binding controls quietly get
     * switched off entirely. Making the release an audited administrator
     * action keeps the control on and the recovery visible.
     */
    public function unbind(User $user, ?User $actor = null, ?string $reason = null): void
    {
        $previous = $user->device_id;

        if ($previous === null) {
            return;
        }

        $user->device_id = null;
        $user->device_bound_at = null;
        $user->save();

        // Any token issued to the old handset must die with the binding —
        // otherwise releasing a *stolen* phone leaves it holding a live
        // session, which is the exact case this is most often used for.
        $user->tokens()->delete();

        Auditor::log(
            action: 'auth.device_released',
            subject: $user,
            meta: array_filter([
                'released_device_id' => $previous,
                'reason' => $reason,
            ]),
            actor: $actor,
            module: 'auth',
        );
    }
}
