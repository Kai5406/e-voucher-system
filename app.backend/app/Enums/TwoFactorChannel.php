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

    public function label(): string
    {
        return match ($this) {
            self::SMS => 'SMS',
            self::EMAIL => 'Email',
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
