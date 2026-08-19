<?php

namespace App\Enums;

/**
 * Languages a message template can be authored in.
 *
 * Values are ISO 639 codes. English is the fallback and is guaranteed to exist
 * for every trigger, because the catalog seeds it; translations are optional
 * and roll out trigger by trigger. A missing translation must never block a
 * message — it goes out in English instead.
 */
enum SmsLanguage: string
{
    case ENGLISH = 'en';

    case CHICHEWA = 'ny';

    case TUMBUKA = 'tum';

    public function label(): string
    {
        return match ($this) {
            self::ENGLISH => 'English',
            self::CHICHEWA => 'Chichewa',
            self::TUMBUKA => 'Tumbuka',
        };
    }

    public static function fallback(): self
    {
        return self::ENGLISH;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
