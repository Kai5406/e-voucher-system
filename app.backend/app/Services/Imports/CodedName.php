<?php

namespace App\Services\Imports;

/**
 * The flat Ministry file carries a serial next to some names. Accepts
 * `Lilongwe (DAO0001)`, `DAO0001 - Lilongwe`, `DAO0001: Lilongwe`, or a bare
 * `DAO0001`, and returns `[name, code]` with either part possibly null.
 */
final class CodedName
{
    private const SERIAL = '(ADD|DAO|EPA|CON|SEC|VIL|ORG|FAR)\d{3,}';

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public static function parse(mixed $cell): array
    {
        $value = trim((string) $cell);
        if ($value === '') {
            return [null, null];
        }
        if (preg_match('/^'.self::SERIAL.'$/i', $value) === 1) {
            return [null, strtoupper($value)];
        }
        if (preg_match('/^(.*?)\s*[\(\[]\s*('.self::SERIAL.')\s*[\)\]]\s*$/i', $value, $m) === 1) {
            return [trim($m[1]) ?: null, strtoupper($m[2])];
        }
        if (preg_match('/^('.self::SERIAL.')\s*[-:–]\s*(.+)$/i', $value, $m) === 1) {
            return [trim($m[3]) ?: null, strtoupper($m[1])];
        }

        return [$value, null];
    }
}
