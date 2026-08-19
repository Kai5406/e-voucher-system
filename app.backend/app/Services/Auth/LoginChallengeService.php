<?php

namespace App\Services\Auth;

use App\Enums\MessageChannel;
use App\Enums\TwoFactorChannel;
use App\Models\AuditEvent;
use App\Models\LoginChallenge;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\Auditor;
use App\Services\Sms\NotificationDispatcher;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Issues and verifies the one-time code that stands between a correct password
 * and an access token.
 *
 * The challenge fires when the login comes from a device we do not recognise —
 * not on every login. A dealer at a rural till would otherwise need a working
 * signal every single morning to open their shop, which turns a security
 * control into an availability outage. Once their handset is bound, they log in
 * with a password alone; the code is what authorises the *binding*.
 */
class LoginChallengeService
{
    /**
     * Codes are short-lived because the delivery channels are not private:
     * an SMS sits on a lock screen and an inbox stays open. Five minutes is
     * long enough to read a message and type six digits.
     */
    public const TTL_SECONDS = 300;

    /**
     * Minimum gap between resends, so the resend button cannot be turned into
     * a way of billing our own SMS account or flooding someone's handset.
     */
    public const RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(
        private readonly NotificationDispatcher $sms,
    ) {}

    /**
     * Pick the delivery channel from the surface the login came from.
     *
     * A request carrying a device ID is the redemption app: the person is
     * holding the phone, so SMS lands in front of them. A request without one
     * is the web console, where an inbox is the thing actually open. Each falls
     * back to the other when the preferred destination is missing, so an
     * account without a phone can still be recovered from the web.
     */
    public function channelFor(User $user, ?string $deviceId): TwoFactorChannel
    {
        // A phone that is present but unusable (truncated, mistyped) is the same
        // as no phone for this purpose — falling back to email beats sending a
        // code into the void and telling the clerk to check a handset that will
        // never buzz.
        $hasUsablePhone = $this->sms->normalize($user->phone) !== null;

        if (filled($deviceId)) {
            return $hasUsablePhone ? TwoFactorChannel::SMS : TwoFactorChannel::EMAIL;
        }

        return filled($user->email) ? TwoFactorChannel::EMAIL : TwoFactorChannel::SMS;
    }

    /**
     * Create a challenge and send the code.
     *
     * Any earlier pending challenge for this user is consumed first: leaving
     * several live codes on one account multiplies the guessing surface for no
     * benefit, and users invariably type the newest one anyway.
     */
    public function issue(User $user, ?string $deviceId): LoginChallenge
    {
        $channel = $this->channelFor($user, $deviceId);
        $destination = $this->destinationFor($user, $channel);

        if ($destination === null) {
            Auditor::log(
                action: 'auth.challenge_undeliverable',
                subject: $user,
                meta: [
                    'error' => 'Account has neither a phone number nor an email address for the second factor.',
                    'channel' => $channel->value,
                ],
                actor: $user,
                outcome: AuditEvent::OUTCOME_FAILURE,
                module: 'auth',
            );

            throw ValidationException::withMessages([
                'email' => 'This account cannot be verified: it has no phone number or email address on file. '
                    .'Ask an administrator to add one.',
            ]);
        }

        $this->invalidatePending($user);

        $code = $this->generateCode();

        $challenge = LoginChallenge::create([
            'user_id' => $user->getKey(),
            'channel' => $channel,
            'destination' => $destination,
            'code_hash' => Hash::make($code),
            'device_id' => $deviceId,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS),
            'ip' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255) ?: null,
        ]);

        $this->deliver($user, $challenge, $code);

        Auditor::log(
            action: 'auth.challenge_issued',
            subject: $user,
            meta: [
                'channel' => $channel->value,
                'destination' => $channel->mask($destination),
                'device_id' => $deviceId,
            ],
            actor: $user,
            module: 'auth',
        );

        return $challenge;
    }

    /**
     * Re-send the code for an existing pending challenge.
     *
     * Deliberately re-uses the same challenge row with a fresh code rather than
     * opening a new one, so `attempts` keeps counting across resends — otherwise
     * resending would reset the brute-force budget.
     */
    public function resend(LoginChallenge $challenge): LoginChallenge
    {
        if (! $challenge->isPending()) {
            throw ValidationException::withMessages([
                'challenge_id' => 'This verification has expired. Sign in again to get a new code.',
            ]);
        }

        $secondsSinceIssue = $challenge->updated_at->diffInSeconds(now());
        if ($secondsSinceIssue < self::RESEND_COOLDOWN_SECONDS) {
            throw ValidationException::withMessages([
                'challenge_id' => 'Please wait '
                    .(self::RESEND_COOLDOWN_SECONDS - (int) $secondsSinceIssue)
                    .' seconds before requesting another code.',
            ]);
        }

        $code = $this->generateCode();

        $challenge->code_hash = Hash::make($code);
        $challenge->expires_at = now()->addSeconds(self::TTL_SECONDS);
        $challenge->save();

        $this->deliver($challenge->user, $challenge, $code);

        Auditor::log(
            action: 'auth.challenge_resent',
            subject: $challenge->user,
            meta: [
                'channel' => $challenge->channel->value,
                'destination' => $challenge->channel->mask($challenge->destination),
            ],
            actor: $challenge->user,
            module: 'auth',
        );

        return $challenge;
    }

    /**
     * Check a submitted code and consume the challenge on success.
     *
     * Every rejection returns the same message. Distinguishing "wrong code"
     * from "expired" from "too many attempts" tells someone probing the
     * endpoint exactly how close they are and how much budget is left.
     */
    public function verify(LoginChallenge $challenge, string $code): LoginChallenge
    {
        if (! $challenge->isPending()) {
            $this->auditFailure($challenge, $challenge->isExhausted()
                ? 'Too many incorrect codes.'
                : ($challenge->isConsumed() ? 'Code already used.' : 'Code expired.'));

            throw $this->rejection();
        }

        // Count the attempt before checking it, so a crash between the two
        // cannot be used to get a free guess.
        $challenge->increment('attempts');

        if (! Hash::check($code, $challenge->code_hash)) {
            $this->auditFailure($challenge, 'Incorrect code.');

            throw $this->rejection();
        }

        $challenge->consumed_at = now();
        $challenge->save();

        return $challenge;
    }

    /**
     * Consume any pending challenges for a user without verifying them.
     */
    public function invalidatePending(User $user): void
    {
        LoginChallenge::query()
            ->where('user_id', $user->getKey())
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    /**
     * Queue the code on whichever channel the challenge chose.
     *
     * Both channels go through the outbox. Email used to be sent inline from
     * the request, which made it the one notification nobody could see the
     * status of, retry, or hold during an outage — and it put an SMTP round
     * trip inside the login request.
     */
    private function deliver(User $user, LoginChallenge $challenge, string $code): void
    {
        $this->sms->send(
            to: $challenge->destination,
            templateCode: 'LOGIN_CODE',
            variables: [
                'code' => $code,
                'minutes' => (string) (int) (self::TTL_SECONDS / 60),
            ],
            correlationType: OutboxMessage::CORRELATION_LOGIN_CHALLENGE,
            correlationId: $challenge->getKey(),
            channel: $challenge->channel === TwoFactorChannel::SMS
                ? MessageChannel::SMS
                : MessageChannel::EMAIL,
        );
    }

    /**
     * Where the code will actually be delivered, in the form it will be sent.
     *
     * Phone numbers are normalised to E.164 here rather than left in the local
     * form the account was captured in. The stored destination is evidence of
     * where a code went, and it is what the masked value shown to the user is
     * derived from — both are wrong if this says "0888123456" while the gateway
     * was handed "+265888123456". Normalising here also means an unusable
     * number fails now, with a clear message, instead of silently going nowhere.
     */
    private function destinationFor(User $user, TwoFactorChannel $channel): ?string
    {
        if ($channel === TwoFactorChannel::EMAIL) {
            return filled($user->email) ? (string) $user->email : null;
        }

        return $this->sms->normalize($user->phone);
    }

    /**
     * Six digits, uniformly random, zero-padded so "004312" is as likely as
     * any other value.
     */
    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function auditFailure(LoginChallenge $challenge, string $error): void
    {
        Auditor::log(
            action: 'auth.challenge_failed',
            subject: $challenge->user,
            meta: [
                'error' => $error,
                'channel' => $challenge->channel->value,
                'attempts' => $challenge->attempts,
                'device_id' => $challenge->device_id,
            ],
            actor: $challenge->user,
            outcome: AuditEvent::OUTCOME_FAILURE,
            module: 'auth',
        );
    }

    private function rejection(): ValidationException
    {
        return ValidationException::withMessages([
            'code' => 'That code is not valid. Check the code and try again, or request a new one.',
        ]);
    }
}
