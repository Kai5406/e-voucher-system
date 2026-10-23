<?php

namespace App\Enums\Concerns;

/**
 * Shared helpers for string-backed enums: the list of raw values (for
 * validation rules and TS unions), and value => label pairs for selects.
 * Enums that use this trait must implement `label()`.
 */
trait EnumHelpers
{
    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * Validation rule fragment: `in:a,b,c`.
     */
    public static function rule(): string
    {
        return 'in:'.implode(',', self::values());
    }
}
