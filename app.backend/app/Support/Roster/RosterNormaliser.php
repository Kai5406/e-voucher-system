<?php

namespace App\Support\Roster;

use App\Rules\NationalId;

/**
 * Turns one messy roster cell into something searchable, without ever
 * pretending it is clean.
 *
 * Every rule here exists because of a real value in PMU's first file
 * (SAPP_II_Supported_EPAs.xlsx, 22,999 rows, 2026-10-23). The counts in the
 * comments are from that file, so if a later file behaves differently the
 * numbers are the thing to re-check.
 *
 * This class is deliberately all static and side-effect free: the importer
 * and the live matching endpoint MUST normalise identically, or a farmer
 * typed in the field will not find the row that the import created.
 */
final class RosterNormaliser
{
    /**
     * Values that are a field worker saying "I don't have it" rather than an
     * identifier. Compared after upper-casing and trimming.
     *
     * @var list<string>
     */
    private const NOT_AN_ID = ['MISSING', 'LOST', 'NONE', 'NIL', 'N/A', 'NA', 'NAN', 'NULL', '-', '--', '?'];

    /**
     * Values that appear in the Gender column but are not a gender: 34 rows
     * say "NAN", and single rows say S, C, MM, L. They become null rather
     * than being forced into M or F.
     *
     * @var list<string>
     */
    private const GENDER_MALE = ['M', 'MALE'];

    /** @var list<string> */
    private const GENDER_FEMALE = ['F', 'FEMALE'];

    /**
     * A name, upper-cased with punctuation dropped and runs of whitespace
     * collapsed, for comparing. "Samuel  Vincent-Tembo" -> "SAMUEL VINCENT
     * TEMBO". Returns null for a blank cell (2 rows in the first file).
     */
    public static function name(?string $value): ?string
    {
        $value = (string) $value;
        // Punctuation to spaces, not to nothing: a hyphen usually stands
        // between two words rather than inside one.
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? '';
        $value = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $value) ?? ''));

        return $value === '' ? null : mb_substr($value, 0, 180);
    }

    /**
     * A national ID reduced to upper-case alphanumerics, or null when the
     * cell is not an attempt at an ID at all.
     *
     * Note what this does NOT do: it does not pad, truncate or repair. 410
     * rows hold 7 characters and 204 hold 9; those come back as-is and are
     * reported as badly formed. Guessing a missing character would invent a
     * different person's identity.
     */
    public static function nationalId(?string $value): ?string
    {
        $value = mb_strtoupper(trim((string) $value));

        if ($value === '' || in_array($value, self::NOT_AN_ID, true)) {
            return null;
        }

        $value = preg_replace('/[^A-Z0-9]/', '', $value) ?? '';

        if ($value === '' || in_array($value, self::NOT_AN_ID, true)) {
            return null;
        }

        return mb_substr($value, 0, 60);
    }

    /**
     * Whether a normalised ID is the shape the National Registration Bureau
     * issues — exactly 8 alphanumerics. 95.3% of the first file passes.
     *
     * Defers to App\Rules\NationalId so there is one definition of the shape
     * in the codebase, shared with the registration forms.
     */
    public static function nationalIdWellFormed(?string $normalised): bool
    {
        if ($normalised === null) {
            return false;
        }

        return NationalId::matches($normalised);
    }

    /**
     * M, F, or null. Junk becomes null rather than a guess: gender decides
     * nothing about entitlement, so a wrong guess buys nothing and costs the
     * beneficiary's record being wrong.
     */
    public static function gender(?string $value): ?string
    {
        $value = mb_strtoupper(trim((string) $value));

        if (in_array($value, self::GENDER_MALE, true)) {
            return 'M';
        }

        if (in_array($value, self::GENDER_FEMALE, true)) {
            return 'F';
        }

        return null;
    }

    /**
     * A reference-data name (district, EPA, section, FO) flattened for
     * case-insensitive, spelling-tolerant comparison: upper-cased, non-letters
     * dropped entirely, and the trailing word "SECTION" removed.
     *
     * The first file needs all three of those: "Njewe Section" against our
     * "Njewe", "MALINGOWE" against "Malingowe", "Etchiyeni" against
     * "Etchiyen". The last one still needs the alias map — see RosterAliases.
     */
    public static function referenceKey(?string $value): string
    {
        $value = mb_strtoupper(trim((string) $value));
        $value = preg_replace('/\s+SECTION$/', '', $value) ?? $value;

        return preg_replace('/[^A-Z0-9]/', '', $value) ?? '';
    }
}
