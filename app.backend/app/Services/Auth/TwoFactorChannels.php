<?php

namespace App\Services\Auth;

use App\Enums\TwoFactorChannel;
use App\Models\User;
use App\Services\Sms\NotificationDispatcher;

/**
 * Which second factors this installation can actually deliver, for this user.
 *
 * Two questions have to be answered together and are easy to confuse:
 *
 *  - **Is the channel configured?** SMS with `SMS_GATEWAY=log` and email with
 *    `MAIL_MAILER=log` both "work" in the sense that the code is written down
 *    somewhere. Neither reaches a human. Offering them is how an officer ends
 *    up staring at a phone that will never buzz, and how a programme believes
 *    it has two-factor authentication when what it has is a log file.
 *  - **Does this user have what the channel needs?** A configured SMS gateway
 *    is no use to an account with no phone number.
 *
 * A channel is offered only when both are true. The user picks from what is
 * left; where only one survives, there is no choice to make.
 *
 * ## The deliberate exception
 *
 * When nothing survives, sign-in does not stop. A brand-new deployment has no
 * SMTP relay, no SMS credit and nobody enrolled in an authenticator — and the
 * first administrator has to get in to set any of that up. So the code falls
 * back to whatever can be written down, and {@see fallbackIsLogged()} says so,
 * loudly, in the response. That is a worse security position and the operator
 * is told about it rather than left to discover it.
 */
class TwoFactorChannels
{
    public function __construct(
        private readonly NotificationDispatcher $sms,
        private readonly TotpService $totp,
    ) {}

    /**
     * The channels this user may choose from, best first.
     *
     * The authenticator leads where it is enrolled: it costs nothing, needs
     * no network, and the user has already proved they can read a code from
     * it. SMS comes before email on a device login because the person is
     * holding the phone.
     *
     * @return list<TwoFactorChannel>
     */
    public function availableFor(User $user, ?string $deviceId = null): array
    {
        $channels = [];

        if ($this->totp->isEnabled($user)) {
            $channels[] = TwoFactorChannel::TOTP;
        }

        $sms = $this->smsUsableFor($user);
        $email = $this->emailUsableFor($user);

        if (filled($deviceId)) {
            if ($sms) {
                $channels[] = TwoFactorChannel::SMS;
            }
            if ($email) {
                $channels[] = TwoFactorChannel::EMAIL;
            }

            return $channels;
        }

        if ($email) {
            $channels[] = TwoFactorChannel::EMAIL;
        }
        if ($sms) {
            $channels[] = TwoFactorChannel::SMS;
        }

        return $channels;
    }

    /**
     * The channel to use when the caller did not choose one.
     */
    public function defaultFor(User $user, ?string $deviceId = null): TwoFactorChannel
    {
        return $this->availableFor($user, $deviceId)[0]
            ?? $this->fallbackFor($user, $deviceId);
    }

    /**
     * Whether a chosen channel is one this user may actually use.
     *
     * Checked on the server rather than trusted from the request: a client
     * that asks for SMS on an account with no phone would otherwise send a
     * code into the void and leave the person waiting.
     */
    public function isAvailable(User $user, TwoFactorChannel $channel, ?string $deviceId = null): bool
    {
        return in_array($channel, $this->availableFor($user, $deviceId), strict: true);
    }

    /**
     * True when no channel is properly configured and the code will only be
     * written to a log.
     *
     * The API says this out loud so a console can show it, because the
     * alternative is an administrator who believes the system is protected.
     */
    public function fallbackIsLogged(User $user, ?string $deviceId = null): bool
    {
        return $this->availableFor($user, $deviceId) === [];
    }

    /**
     * Is there a gateway that will actually put an SMS on a phone, and does
     * this user have a number it can be put on?
     */
    public function smsUsableFor(User $user): bool
    {
        return $this->smsConfigured() && $this->sms->normalize($user->phone) !== null;
    }

    /**
     * Is there a mail transport that will actually deliver, and does this
     * user have an address?
     */
    public function emailUsableFor(User $user): bool
    {
        return $this->emailConfigured() && filled($user->email);
    }

    /**
     * A real SMS gateway, switched on.
     *
     * `log` is the driver that writes to a file instead of sending. It is the
     * right default for a development machine and it is not a second factor.
     */
    public function smsConfigured(): bool
    {
        return config('sms.enabled') === true
            && ! in_array((string) config('sms.gateway'), ['log', ''], strict: true);
    }

    /**
     * A real mail transport.
     *
     * `log` writes the message to storage/logs and `array` keeps it in memory
     * for tests. Both deliver to nobody.
     */
    public function emailConfigured(): bool
    {
        return ! in_array((string) config('mail.default'), ['log', 'array', ''], strict: true);
    }

    /**
     * Last resort when nothing is configured: send where the account has an
     * address at all, so a first administrator can read the code out of the
     * log and get in to configure the rest.
     */
    private function fallbackFor(User $user, ?string $deviceId): TwoFactorChannel
    {
        $hasPhone = $this->sms->normalize($user->phone) !== null;

        if (filled($deviceId)) {
            return $hasPhone ? TwoFactorChannel::SMS : TwoFactorChannel::EMAIL;
        }

        return filled($user->email) ? TwoFactorChannel::EMAIL : TwoFactorChannel::SMS;
    }
}
