<?php

namespace App\Enums;

/**
 * How a notification reaches its recipient.
 *
 * The channel belongs to the message, not the trigger: a sign-in code goes by
 * SMS to someone holding the redemption app and by email to someone at the web
 * console, and it is the same trigger either way.
 */
enum MessageChannel: string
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
     * Whether this channel bills per message segment — the reason the builder
     * shows a segment count for SMS and not for email.
     */
    public function isMetered(): bool
    {
        return $this === self::SMS;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
