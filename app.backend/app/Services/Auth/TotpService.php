<?php

namespace App\Services\Auth;

use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Auditor;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * The authenticator-app second factor.
 *
 * A shared secret is agreed once, at enrolment, and after that both sides
 * compute the same six digits from that secret and the current 30-second step
 * of the clock. Nothing is sent and nothing is paid for, which is the whole
 * reason this channel exists here: a console user in a district office with
 * no SMTP relay and no SMS credit has no other working second factor.
 *
 * Two things in here are not optional and are easy to leave out:
 *
 *  1. **A code is spent once.** A TOTP code is valid for the whole step, and
 *     the verifier accepts a step either side of it for clock drift — so one
 *     code is good for about ninety seconds. Without recording the step that
 *     was used, a code glimpsed over a shoulder or typed into a phishing page
 *     can be replayed inside that window. `verifyKeyNewer` returns the step
 *     it matched; storing it makes every code single-use.
 *
 *  2. **An unconfirmed secret is not a second factor.** Enrolment writes the
 *     secret, but the account is not protected by it until the user has typed
 *     one code back. Accepting an unconfirmed secret at sign-in would lock
 *     out anybody whose setup was interrupted between the two steps.
 */
class TotpService
{
    /**
     * How many 30-second steps either side of now are accepted.
     *
     * One step is about ninety seconds of tolerance in total. Phones on this
     * programme are cheap and their clocks drift; two steps would be kinder
     * still and would also treble the window a stolen code stays alive in.
     */
    public const WINDOW = 1;

    /**
     * How many codes are handed out for getting back in without the phone.
     */
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(
        private readonly Google2FA $google2fa,
    ) {}

    /**
     * A fresh secret. Not stored by this call — enrolment is two steps, and
     * the first one must not touch the account's existing protection.
     */
    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * The `otpauth://` string an authenticator app expects behind a QR code.
     *
     * The account label carries the email rather than the name, because a
     * person with access to two environments of this system needs to tell the
     * two entries apart in a list, and names repeat.
     */
    public function provisioningUri(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(
            (string) config('app.name'),
            (string) $user->email,
            $secret,
        );
    }

    /**
     * The secret in groups of four, for somebody typing it in by hand.
     *
     * Always offered beside the QR code. A phone with a broken camera, a
     * cracked screen or no camera permission is ordinary, and without this
     * those people simply cannot enrol.
     */
    public function readableSecret(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    /**
     * Whether this account can be signed into with an authenticator app.
     */
    public function isEnabled(User $user): bool
    {
        return filled($user->totp_secret) && $user->totp_confirmed_at !== null;
    }

    /**
     * Step one of enrolment: keep a secret against the account, unconfirmed.
     *
     * Overwrites any half-finished enrolment, so somebody who abandoned the
     * setup on another phone simply starts again. It deliberately does NOT
     * touch a confirmed secret — see the guard in the controller — because
     * that would turn "show me the QR code again" into a way of disabling
     * somebody's second factor.
     */
    public function beginEnrolment(User $user): string
    {
        $secret = $this->generateSecret();

        $user->totp_secret = $secret;
        $user->totp_confirmed_at = null;
        $user->totp_last_used_step = null;
        $user->save();

        return $secret;
    }

    /**
     * Step two: the user proves the app is working, and only then is the
     * account actually protected by it.
     *
     * @return list<string>|null The recovery codes, or null when the code was
     *                           wrong. They are shown exactly once.
     */
    public function confirmEnrolment(User $user, string $code): ?array
    {
        if (blank($user->totp_secret)) {
            return null;
        }

        $step = $this->matchingStep($user, $code);

        if ($step === null) {
            Auditor::log(
                action: 'auth.totp_enrolment_failed',
                subject: $user,
                meta: ['error' => 'The code from the app did not match.'],
                actor: $user,
                outcome: AuditEvent::OUTCOME_FAILURE,
                module: 'auth',
            );

            return null;
        }

        $codes = $this->generateRecoveryCodes();

        $user->totp_confirmed_at = now();
        $user->totp_last_used_step = $step;
        $user->totp_recovery_codes = $codes;
        $user->save();

        Auditor::log(
            action: 'auth.totp_enabled',
            subject: $user,
            meta: ['recovery_codes_issued' => count($codes)],
            actor: $user,
            module: 'auth',
        );

        return $codes;
    }

    /**
     * Check a code at sign-in and spend it.
     *
     * Accepts either a code from the app or one of the recovery codes, because
     * at the moment of signing in the user knows only that they are holding
     * six digits or a longer string and want to get in. Telling the two apart
     * for them is this method's job.
     */
    public function verify(User $user, string $code): bool
    {
        if (! $this->isEnabled($user)) {
            return false;
        }

        $step = $this->matchingStep($user, $code);

        if ($step !== null) {
            // Spent. The same code cannot be used again in this step or any
            // earlier one, which is what closes the replay window.
            $user->totp_last_used_step = $step;
            $user->save();

            return true;
        }

        return $this->consumeRecoveryCode($user, $code);
    }

    /**
     * Turn the authenticator off and forget everything about it.
     *
     * The secret is cleared rather than kept "in case they come back": a
     * secret nobody is using is a credential nobody is watching, and the
     * enrolment flow mints a new one in a second.
     */
    public function disable(User $user): void
    {
        $user->totp_secret = null;
        $user->totp_confirmed_at = null;
        $user->totp_last_used_step = null;
        $user->totp_recovery_codes = null;
        $user->save();

        Auditor::log(
            action: 'auth.totp_disabled',
            subject: $user,
            actor: $user,
            module: 'auth',
        );
    }

    /**
     * A fresh set of recovery codes, invalidating the old ones.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->generateRecoveryCodes();

        $user->totp_recovery_codes = $codes;
        $user->save();

        Auditor::log(
            action: 'auth.totp_recovery_codes_regenerated',
            subject: $user,
            meta: ['count' => count($codes)],
            actor: $user,
            module: 'auth',
        );

        return $codes;
    }

    /**
     * How many recovery codes are left unspent.
     */
    public function recoveryCodesRemaining(User $user): int
    {
        return count($user->totp_recovery_codes ?? []);
    }

    /**
     * The step a code matches, or null.
     *
     * `verifyKeyNewer` refuses anything at or before the last step this
     * account spent, which is what makes a code single-use. A first use after
     * enrolment passes `null` and is compared against the whole window.
     */
    private function matchingStep(User $user, string $code): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $result = $this->google2fa->verifyKeyNewer(
            (string) $user->totp_secret,
            $code,
            $user->totp_last_used_step,
            self::WINDOW,
        );

        // The library answers `false` for a mismatch and the matched timestamp
        // otherwise — and that timestamp can legitimately be 0 in tests, so
        // this has to be an identity check rather than a truthy one.
        return $result === false ? null : (int) $result;
    }

    /**
     * Spend one recovery code, if the string is one.
     *
     * Codes are compared in constant time and removed on use. A recovery code
     * is a password that gets past the second factor, so one that stays valid
     * after it has been used — written on a page, photographed, shared in a
     * WhatsApp group — is simply a weaker password on the account forever.
     */
    private function consumeRecoveryCode(User $user, string $candidate): bool
    {
        $codes = $user->totp_recovery_codes ?? [];
        $candidate = strtoupper(trim($candidate));

        foreach ($codes as $index => $code) {
            if (! hash_equals($code, $candidate)) {
                continue;
            }

            unset($codes[$index]);
            $user->totp_recovery_codes = array_values($codes);
            $user->save();

            Auditor::log(
                action: 'auth.totp_recovery_code_used',
                subject: $user,
                meta: ['remaining' => count($codes)],
                actor: $user,
                module: 'auth',
            );

            return true;
        }

        return false;
    }

    /**
     * Readable, unambiguous, and long enough to be worth nothing to a guesser.
     *
     * @return list<string>
     */
    private function generateRecoveryCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODE_COUNT))
            ->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))
            ->all();
    }
}
