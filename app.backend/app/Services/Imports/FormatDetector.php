<?php

namespace App\Services\Imports;

/**
 * Classifies an upload by its headers, before any row is read, so an operator
 * who picked the wrong file is told immediately instead of after 23,000 rows.
 *
 * Ported from the FISP 2026/27 redemption system and cut down to the one
 * shape this programme imports. The method survives the cut: recognition is
 * by which canonical fields the header names, never by file name or sheet
 * order, because PMU renames both.
 */
final class FormatDetector
{
    /**
     * PMU's beneficiary list: the admin hierarchy, an FO, a person and an ID,
     * one row per beneficiary. The 2026-10-23 template is this shape.
     */
    public const BENEFICIARY_ROSTER = 'beneficiary_roster';

    public const UNKNOWN = 'unknown';

    /**
     * Fields that must be present. Anything less is not a beneficiary list,
     * whatever the file is called.
     *
     * @var list<string>
     */
    private const REQUIRED = ['full_name'];

    /**
     * At least two of these must be present as well, which is what separates
     * a beneficiary list from an unrelated sheet that happens to have a Name
     * column.
     *
     * @var list<string>
     */
    private const SUPPORTING = ['district', 'epa', 'section', 'organisation', 'organisation_code', 'national_id', 'beneficiary_serial'];

    public static function detect(SpreadsheetReader $reader): string
    {
        $sheets = $reader->sheetNames();

        // Every sheet is checked, not just the first: PMU splits the list one
        // sheet per district ("Mzimba South", "Balaka"), and a cover sheet in
        // front of them would otherwise decide the answer.
        foreach ($sheets as $sheet) {
            if (self::matchesRoster($reader->headers($sheet))) {
                return self::BENEFICIARY_ROSTER;
            }
        }

        return self::UNKNOWN;
    }

    /**
     * Sheets in this workbook that look like a beneficiary list. The parser
     * imports these and reports the rest as skipped rather than failing the
     * whole file for one stray tab.
     *
     * @return list<string>
     */
    public static function rosterSheets(SpreadsheetReader $reader): array
    {
        $sheets = [];

        foreach ($reader->sheetNames() as $sheet) {
            if (self::matchesRoster($reader->headers($sheet))) {
                $sheets[] = $sheet;
            }
        }

        return $sheets;
    }

    /**
     * @param  list<string>  $headers
     */
    private static function matchesRoster(array $headers): bool
    {
        $fields = HeaderMatcher::fieldsIn($headers);

        foreach (self::REQUIRED as $field) {
            if (! in_array($field, $fields, true)) {
                return false;
            }
        }

        return count(array_intersect(self::SUPPORTING, $fields)) >= 2;
    }
}
