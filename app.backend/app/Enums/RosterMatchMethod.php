<?php

namespace App\Enums;

/**
 * How a roster row got bound to a farmer. Recorded so the data-cleaning
 * report can say how much of the marry-up was automatic and how much was an
 * enumerator's judgement — the second number is the one PMU will be asked
 * about.
 */
enum RosterMatchMethod: string
{
    /** The scanned national ID equalled the roster's, exactly. */
    case NATIONAL_ID = 'NATIONAL_ID';

    /** Name agreed inside the same FO; the national ID did not, or was blank. */
    case NAME = 'NAME';

    /** An enumerator picked the row from a shortlist. Always needs a note. */
    case MANUAL = 'MANUAL';

    public function label(): string
    {
        return match ($this) {
            self::NATIONAL_ID => 'National ID matched',
            self::NAME => 'Name matched in the same FO',
            self::MANUAL => 'Chosen by the enumerator',
        };
    }

    /** True when a human made the call and the note is therefore required. */
    public function needsNote(): bool
    {
        return $this === self::MANUAL;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
