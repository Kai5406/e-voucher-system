<?php

namespace App\Enums;

/**
 * How a voucher number is made.
 *
 * Two formats, because the programme has not settled the argument and may
 * never settle it to anyone's satisfaction. Making this a toggle rather than a
 * rewrite means the decision can change without touching the allocation
 * pipeline, the redemption path or the printed sheet.
 *
 * The two are not equally safe, and the difference is worth stating plainly
 * wherever this enum is read:
 *
 * - **RANDOM** codes are unguessable. The code is its own password: knowing
 *   one tells you nothing about any other.
 * - **SEQUENTIAL** codes are guessable by design. `MZS014-0001` tells anybody
 *   holding it that `MZS014-0002` exists and belongs to the next person on the
 *   list. That is the price of being able to print a sheet before anybody is
 *   enrolled, which is what the programme is being asked for.
 *
 * So a sequential number must never be the only thing that authorises a
 * hand-over. The second factor at the counter — a fingerprint, or the scanned
 * ID card — is not a nice-to-have under this format, it is what makes it
 * survivable. See `documentation/fingerprint-biometrics.md`.
 */
enum VoucherCodeFormat: string
{
    /**
     * `V-XXXXXXXX` — eight characters from a CSPRNG, issued at allocation.
     *
     * The original format, and the safe one. A code cannot exist before the
     * voucher does, so nothing can be printed in advance.
     */
    case RANDOM = 'RANDOM';

    /**
     * `MZS014-0001` — the farmer organisation's code plus a sequence.
     *
     * Generated onto the roster line, which means it exists before enrolment
     * and a per-FO sheet can be printed and handed out. That is the only
     * reason to prefer it, and it is a real reason: a programme that cannot
     * reach beneficiaries by SMS has to reach them on paper.
     */
    case SEQUENTIAL = 'SEQUENTIAL';

    /**
     * `BLK001-0001` — the serial PMU's list already gives, used as it is.
     *
     * Nothing is generated: the serial is copied onto the line. PMU gives two
     * members one serial, so the number is shared; each member's own code is
     * the serial and their place in the pair (`BLK001-0001/1`, `/2`), because
     * each still has their own package. Guessable in the same way as
     * SEQUENTIAL, so the fingerprint and the member's PIN carry the weight.
     */
    case PROVIDED = 'PROVIDED';

    public function label(): string
    {
        return match ($this) {
            self::RANDOM => 'Random (V-XXXXXXXX)',
            self::SEQUENTIAL => 'Sequential by FO (MZS014-0001)',
            self::PROVIDED => 'PMU serial, as provided (BLK001-0001)',
        };
    }

    /**
     * Whether holding one code tells you anything about another.
     *
     * Read by the redemption path, not just by the UI: a guessable code is the
     * reason a second factor stops being optional.
     */
    public function isGuessable(): bool
    {
        return $this !== self::RANDOM;
    }

    /**
     * Whether a code can be made before the voucher exists.
     *
     * The whole point of the sequential format, and what makes a printed sheet
     * possible.
     */
    public function canPreGenerate(): bool
    {
        return $this !== self::RANDOM;
    }

    /**
     * The printed number a code belongs to: the code itself, or for a
     * PROVIDED code the serial before the member's place (`/1`). RANDOM and
     * SEQUENTIAL codes never contain a slash.
     */
    public static function numberFor(?string $code): ?string
    {
        return $code === null ? null : explode('/', $code, 2)[0];
    }

    /**
     * What a code in this format looks like, for an officer reading a form.
     */
    public function example(): string
    {
        return match ($this) {
            self::RANDOM => 'V-7K2M9QX4',
            self::SEQUENTIAL => 'MZS014-0001',
            self::PROVIDED => 'BLK001-0001',
        };
    }

    /**
     * The format the system uses when nobody has chosen.
     *
     * RANDOM, deliberately. If the setting is missing, unreadable, or a value
     * this version does not know, the system must fall back to the format that
     * does not hand out guessable numbers — never the other way round.
     */
    public static function default(): self
    {
        return self::RANDOM;
    }

    /**
     * Read a stored or configured value, falling back to [default] rather than
     * failing.
     *
     * A bad setting must not stop allocations. It must quietly produce safe
     * codes while somebody fixes the setting.
     */
    public static function fromSetting(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return is_string($value)
            ? (self::tryFrom(strtoupper(trim($value))) ?? self::default())
            : self::default();
    }
}
