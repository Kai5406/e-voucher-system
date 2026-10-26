<?php

namespace App\Enums;

/**
 * How a login one-time code reaches the person logging in.
 *
 * The channel follows the surface, not a per-user preference: a dealer signing
 * in from the redemption app is standing at a till with a phone in their hand
 * and no inbox, while an officer signing in from the web console has an inbox
 * and may not have their handset at all. Picking by surface means neither one
 * is asked for something they cannot reach.
 */
enum TwoFactorChannel: string
{
    case SMS = 'SMS';

    case EMAIL = 'EMAIL';

    /**
     * An authenticator app on the user's own phone.
     *
     * Unlike the other two this delivers nothing. The code is already on the
     * phone, computed from a shared secret and the clock, which is exactly
     * why it is here: it is the only second factor that works with no SMTP
     * relay, no SMS credit and no network.
     */
    case TOTP = 'TOTP';

    public function label(): string
    {
        return match ($this) {
            self::SMS => 'SMS',
            self::EMAIL => 'Email',
            self::TOTP => 'Authenticator app',
        };
    }

    /**
     * Whether a code has to be sent somewhere for this channel to work.
     *
     * The distinction matters well beyond delivery: a channel that sends
     * nothing has no destination to mask, no resend to offer and no cooldown
     * to enforce.
     */
    public function delivers(): bool
    {
        return $this !== self::TOTP;
    }

    /**
     * What to tell the user to do, in their own words.
     */
    public function instruction(?string $maskedDestination): string
    {
        return match ($this) {
            self::SMS => "We sent a code by SMS to {$maskedDestination}.",
            self::EMAIL => "We sent a code by email to {$maskedDestination}.",
            self::TOTP => 'Open your authenticator app and type the code it shows.',
        };
    }

    /**
     * Partially mask a destination for display.
     *
     * The client has to tell the user where to look without the response
     * becoming an enumeration oracle — "we sent a code to +265 88••••456" is
     * useful to the account owner and near-useless to someone guessing.
     */
    public function mask(string $destination): string
    {
        return match ($this) {
            self::SMS => $this->maskPhone($destination),
            self::EMAIL => $this->maskEmail($destination),
            // Nothing was sent anywhere, so there is nothing to point at.
            self::TOTP => 'your authenticator app',
        };
    }

    private function maskPhone(string $phone): string
    {
        $length = strlen($phone);

        if ($length <= 6) {
            return str_repeat('•', $length);
        }

        return substr($phone, 0, 4).str_repeat('•', $length - 7).substr($phone, -3);
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        $visible = mb_substr($local, 0, 1);
        $masked = $visible.str_repeat('•', max(mb_strlen($local) - 1, 1));

        return $domain === '' ? $masked : $masked.'@'.$domain;
    }
}
