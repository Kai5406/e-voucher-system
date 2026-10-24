<?php

namespace App\Enums;

/**
 * Which finger a stored template came from.
 *
 * The values are names rather than numbers so a row is readable, but
 * {@see code()} gives the ANSI/INCITS 378 and ISO 19794-2 position code,
 * because that is the number a matcher is handed alongside the template. A
 * template compared against the wrong finger does not error — it simply fails
 * to match, which at a redemption counter looks exactly like the wrong person.
 *
 * All ten exist because a beneficiary may have lost a finger, and worn
 * fingertips are ordinary among people who farm by hand. An enrolment that
 * only offered thumbs would turn that into an exclusion.
 */
enum FingerPosition: string
{
    case RIGHT_THUMB = 'RIGHT_THUMB';
    case RIGHT_INDEX = 'RIGHT_INDEX';
    case RIGHT_MIDDLE = 'RIGHT_MIDDLE';
    case RIGHT_RING = 'RIGHT_RING';
    case RIGHT_LITTLE = 'RIGHT_LITTLE';
    case LEFT_THUMB = 'LEFT_THUMB';
    case LEFT_INDEX = 'LEFT_INDEX';
    case LEFT_MIDDLE = 'LEFT_MIDDLE';
    case LEFT_RING = 'LEFT_RING';
    case LEFT_LITTLE = 'LEFT_LITTLE';

    /**
     * The ANSI/ISO finger position code, 1–10.
     */
    public function code(): int
    {
        return match ($this) {
            self::RIGHT_THUMB => 1,
            self::RIGHT_INDEX => 2,
            self::RIGHT_MIDDLE => 3,
            self::RIGHT_RING => 4,
            self::RIGHT_LITTLE => 5,
            self::LEFT_THUMB => 6,
            self::LEFT_INDEX => 7,
            self::LEFT_MIDDLE => 8,
            self::LEFT_RING => 9,
            self::LEFT_LITTLE => 10,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::RIGHT_THUMB => 'Right thumb',
            self::RIGHT_INDEX => 'Right index finger',
            self::RIGHT_MIDDLE => 'Right middle finger',
            self::RIGHT_RING => 'Right ring finger',
            self::RIGHT_LITTLE => 'Right little finger',
            self::LEFT_THUMB => 'Left thumb',
            self::LEFT_INDEX => 'Left index finger',
            self::LEFT_MIDDLE => 'Left middle finger',
            self::LEFT_RING => 'Left ring finger',
            self::LEFT_LITTLE => 'Left little finger',
        };
    }

    /**
     * What enrolment asks for first, in order.
     *
     * Both thumbs, then both index fingers. Thumbs give the largest contact
     * area on a Hamster Plus platen, and asking for one from each hand means a
     * single injured hand does not stop an enrolment.
     */
    public static function preferredOrder(): array
    {
        return [
            self::RIGHT_THUMB,
            self::LEFT_THUMB,
            self::RIGHT_INDEX,
            self::LEFT_INDEX,
        ];
    }
}
