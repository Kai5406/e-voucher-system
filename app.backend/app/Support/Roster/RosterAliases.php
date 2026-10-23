<?php

namespace App\Support\Roster;

/**
 * Spelling bridges between PMU's beneficiary template and our reference data.
 *
 * The reference data is the FISP registration database (via
 * `admin-units:sync-from-fisp`), and it is the authority on names. PMU's
 * spreadsheet is typed by hand. Where the two disagree on spelling, the row
 * must still land in the right section — a beneficiary is not unplaceable
 * because someone wrote a W where the register has a B.
 *
 * Only exact, checked, one-to-one corrections belong here. This is NOT fuzzy
 * matching: two genuinely different sections with similar names must stay
 * separate, so every entry is a decision somebody made and can defend.
 *
 * Keys and values are both RosterNormaliser::referenceKey() output, so case,
 * spaces, punctuation and a trailing "Section" are already handled and do
 * not need an entry.
 */
final class RosterAliases
{
    /**
     * Section spelling in the file -> spelling in our reference data.
     *
     * All seven entries come from SAPP_II_Supported_EPAs.xlsx (2026-10-23),
     * which had 55 sections, 48 of which matched once case and the word
     * "Section" were ignored. These are the remaining seven, each confirmed
     * as the only candidate inside its own EPA:
     *
     *   Emfeni  Kamilabanthu -> Kamilawanthu   (b/w typo)
     *   Emfeni  Malingowe    -> MALINGOWE      (case only; listed for the record)
     *   Mbawa   Etchiyeni    -> Etchiyen       (trailing i)
     *   Mbawa   Ewombeni     -> EWOMBENI       (case only; listed for the record)
     *   Mbawa   Katungubiri  -> Katunguwiri    (b/w typo)
     *   Mjinge  Kamtchenja   -> Kamutchenja    (dropped u)
     *
     * Note: Mjinge also has sections named "Kamchenja" and "Kamteteka", so
     * "Kamtchenja" is genuinely ambiguous to a fuzzy matcher. It is mapped
     * here by hand and must be re-checked with the EPA office if a later
     * file keeps using it.
     *
     * @var array<string, string>
     */
    private const SECTIONS = [
        'KAMILABANTHU' => 'KAMILAWANTHU',
        'ETCHIYENI' => 'ETCHIYEN',
        'KATUNGUBIRI' => 'KATUNGUWIRI',
        'KAMTCHENJA' => 'KAMUTCHENJA',
    ];

    /**
     * District spelling in the file -> spelling in our reference data.
     * None needed yet; the template's two districts match exactly.
     *
     * @var array<string, string>
     */
    private const DISTRICTS = [];

    /**
     * EPA spelling in the file -> spelling in our reference data.
     * None needed yet; all five EPAs in the template match exactly.
     *
     * @var array<string, string>
     */
    private const EPAS = [];

    /** Apply the section bridge to an already-normalised key. */
    public static function section(string $key): string
    {
        return self::SECTIONS[$key] ?? $key;
    }

    public static function district(string $key): string
    {
        return self::DISTRICTS[$key] ?? $key;
    }

    public static function epa(string $key): string
    {
        return self::EPAS[$key] ?? $key;
    }

    /**
     * Every section correction, for the import report and for tests that
     * assert the map has not silently grown.
     *
     * @return array<string, string>
     */
    public static function sectionMap(): array
    {
        return self::SECTIONS;
    }
}
