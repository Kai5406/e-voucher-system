<?php

namespace App\Services\Imports;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Cell coercions shared by the import parsers. Spreadsheet cells arrive raw:
 * dates may be Excel serial numbers, numbers may be strings with spaces and
 * commas, blanks may be empty strings.
 *
 * Ported from the FISP 2026/27 redemption system. The one change: the Excel
 * date serial is converted here rather than through PhpSpreadsheet's
 * `Date::excelToDateTimeObject`, because that library is not a dependency of
 * this project. The arithmetic is four lines and fixed by the file format.
 *
 * Each method returns null for "blank" and `false` for "present but not a
 * valid value of this kind", so a parser can tell the two apart and report
 * the second as a row error.
 */
final class CellValue
{
    /**
     * Excel's day 1 is 1900-01-01, but the serial also counts a 29 February
     * 1900 that never existed, so the usable epoch is 1899-12-30 and serials
     * at or below 60 are ambiguous. Google Sheets and LibreOffice export the
     * same convention.
     */
    private const EXCEL_EPOCH = '1899-12-30';

    public static function str(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // A whole number read from a cell often arrives as a float, and
        // "1234.0" is not the national ID someone typed.
        if (is_float($value) && floor($value) === $value) {
            $value = (string) (int) $value;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Non-negative decimal, or null for blank. Returns false when the cell
     * holds something that is not a number.
     */
    public static function decimal(mixed $value): float|null|false
    {
        $text = self::str($value);

        if ($text === null) {
            return null;
        }

        $text = str_replace([',', ' '], '', $text);

        if (! is_numeric($text)) {
            return false;
        }

        $number = (float) $text;

        return $number < 0 ? false : round($number, 2);
    }

    /**
     * `YYYY-MM-DD`, or null for blank. Returns false when unparseable.
     */
    public static function date(mixed $value): string|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return self::fromExcelSerial((float) $value);
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        // A bare number that arrived as text is still an Excel serial.
        if (preg_match('/^\d+(\.\d+)?$/', $text) === 1) {
            return self::fromExcelSerial((float) $text);
        }

        // Exact formats first, and only when the round trip matches: Carbon's
        // loose parse reads 13/02/2026 as a date and 02/13/2026 as one too,
        // which silently swaps day and month on half a district.
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd M Y', 'd F Y', 'j M Y', 'j F Y', 'Y/m/d', 'M d, Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $text);

                if ($parsed !== null && $parsed->format($format) === $text) {
                    return $parsed->format('Y-m-d');
                }
            } catch (Throwable) {
                // try the next format
            }
        }

        try {
            return Carbon::parse($text)->format('Y-m-d');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether a cell is the literal word a Ministry template leaves in an
     * unfilled serial column.
     */
    public static function isPlaceholder(?string $value): bool
    {
        return $value !== null && mb_strtolower(trim($value)) === 'serial number';
    }

    private static function fromExcelSerial(float $serial): string|false
    {
        // 61 = 1900-03-01, the first day the serial and the calendar agree.
        if ($serial < 61 || $serial > 2958465) {
            return false;
        }

        try {
            return Carbon::parse(self::EXCEL_EPOCH)->addDays((int) floor($serial))->format('Y-m-d');
        } catch (Throwable) {
            return false;
        }
    }
}
