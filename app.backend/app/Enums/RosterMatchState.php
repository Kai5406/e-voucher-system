<?php

namespace App\Enums;

/**
 * Where one roster row stands against the people actually enrolled.
 *
 * UNMATCHED is the default and the honest answer: PMU listed this person and
 * nobody has yet been bound to them. It is not a failure state and it is not
 * a rejection — it says "we have not got to this one, or we could not tell
 * who it is". The programme decides what to do with the leftovers; the system
 * never guesses.
 */
enum RosterMatchState: string
{
    /** Listed by PMU, nobody enrolled against it yet. */
    case UNMATCHED = 'UNMATCHED';

    /** Bound to one enrolled farmer. `farmer_id` is set. */
    case MATCHED = 'MATCHED';

    /**
     * An enumerator looked and says this person is not a real beneficiary
     * here — a duplicate of another row, moved away, or dead. Keeps the
     * evidence row while taking it out of the "still to find" pile.
     */
    case DISCARDED = 'DISCARDED';

    public function label(): string
    {
        return match ($this) {
            self::UNMATCHED => 'Not yet matched',
            self::MATCHED => 'Matched',
            self::DISCARDED => 'Discarded',
        };
    }

    /** Rows still worth an enumerator's attention. */
    public static function open(): self
    {
        return self::UNMATCHED;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
