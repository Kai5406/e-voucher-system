<?php

namespace App\Services\Imports;

use Generator;
use RuntimeException;

/**
 * Streams rows out of an .xlsx or .csv, keyed by normalised header name.
 *
 * Ported from the FISP 2026/27 redemption system with one deliberate cut:
 * that version falls back to PhpSpreadsheet for .xls and for .xlsx sheets
 * whose formulas have no cached value. PhpSpreadsheet is not a dependency of
 * this project and adding one needs approval, so this reader handles the two
 * formats PMU actually sends — .xlsx straight from its XML (`XlsxStream`,
 * also ported, zero dependencies) and .csv through fgetcsv.
 *
 * If a legacy .xls ever turns up, it is refused with a message telling the
 * operator to save it as .xlsx, which is a ten-second job and better than a
 * silent half-import. Adding the library later changes only this class.
 *
 * The public API is unchanged from the FISP original, so the parsers and
 * FormatDetector port across untouched.
 */
class SpreadsheetReader
{
    /** How far down the header may sit (a title line or two above it). */
    public const HEADER_SCAN_ROWS = 10;

    /** The single pseudo-sheet name a .csv presents. */
    public const CSV_SHEET = 'csv';

    /**
     * @var array<string, int> sheet => header row number
     */
    private array $headerRows = [];

    /**
     * @var array<string, list<string>> sheet => header cells
     */
    private array $headers = [];

    private ?XlsxStream $stream = null;

    private bool $streamChecked = false;

    public function __construct(private readonly string $path) {}

    /**
     * @return list<string>
     */
    public function sheetNames(): array
    {
        $stream = $this->stream();

        if ($stream !== null) {
            return $stream->sheetNames();
        }

        if ($this->isCsv()) {
            return [self::CSV_SHEET];
        }

        throw new RuntimeException(
            'Only .xlsx and .csv files can be read. Open this file in Excel and use '
            .'"Save As" to produce an .xlsx, then upload that.'
        );
    }

    /**
     * Rows per sheet, for the batch's total before it starts. Costs a second
     * pass over the file, which is cheap next to the import itself.
     *
     * @return array<string, int>
     */
    public function rowCounts(): array
    {
        $counts = [];

        foreach ($this->sheetNames() as $sheet) {
            $stream = $this->stream();
            $highest = $stream?->highestRow($sheet);

            if ($highest !== null) {
                $counts[$sheet] = max(0, $highest - $this->headerRow($sheet));

                continue;
            }

            $rows = 0;

            foreach ($this->rows($sheet) as $ignored) {
                $rows++;
            }

            $counts[$sheet] = $rows;
        }

        return $counts;
    }

    /**
     * The header cells of a sheet.
     *
     * The header is the first row that names at least three known columns
     * (within the first ten rows), so a merged title line above the Ministry's
     * header does no harm — PMU's beneficiary template has exactly that. A
     * sheet with no such row keeps row 1.
     *
     * @return list<string>
     */
    public function headers(?string $sheet = null): array
    {
        $key = $sheet ?? '';

        if (isset($this->headers[$key])) {
            return $this->headers[$key];
        }

        $best = [1, []];

        foreach ($this->rawRows($sheet, 1, self::HEADER_SCAN_ROWS) as $rowNumber => $row) {
            $cells = array_map(fn ($cell) => trim((string) $cell), $row);

            if ($rowNumber === 1) {
                $best = [1, $cells];
            }

            if (count(HeaderMatcher::fieldsIn($cells)) >= 3) {
                $best = [$rowNumber, $cells];
                break;
            }
        }

        [$this->headerRows[$key], $this->headers[$key]] = $best;

        return $this->headers[$key];
    }

    /** Row number of the header (1 unless a title sits above it). */
    public function headerRow(?string $sheet = null): int
    {
        $this->headers($sheet);

        return $this->headerRows[$sheet ?? ''] ?? 1;
    }

    /**
     * Yields `[rowNumber, [headerKey => value]]` for every non-empty data row.
     *
     * @return Generator<int, array{0: int, 1: array<string, mixed>}>
     */
    public function rows(?string $sheet = null): Generator
    {
        $headers = $this->headers($sheet);
        $keys = array_map(fn (string $header) => HeaderMatcher::key($header), $headers);

        foreach ($this->rawRows($sheet, $this->headerRow($sheet) + 1) as $rowNumber => $cells) {
            $row = [];
            $empty = true;

            foreach ($keys as $index => $key) {
                if ($key === '') {
                    continue;
                }

                $value = $cells[$index] ?? null;

                if (is_string($value)) {
                    $value = trim($value);
                    $value = $value === '' ? null : $value;
                }

                if ($value !== null) {
                    $empty = false;
                }

                $row[$key] = $value;
            }

            if (! $empty) {
                yield [$rowNumber, $row];
            }
        }
    }

    /**
     * Raw cells by column index, keyed by 1-based row number.
     *
     * @return Generator<int, array<int, mixed>>
     */
    private function rawRows(?string $sheet, int $from = 1, ?int $to = null): Generator
    {
        $stream = $this->stream();

        if ($stream !== null) {
            yield from $stream->rows($sheet, $from, $to);

            return;
        }

        yield from $this->csvRows($from, $to);
    }

    /**
     * @return Generator<int, array<int, string>>
     */
    private function csvRows(int $from, ?int $to): Generator
    {
        $handle = fopen($this->path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Cannot read {$this->path}");
        }

        try {
            // A UTF-8 BOM would otherwise become part of the first header
            // cell, which breaks header matching on the very first column.
            $first = fgets($handle, 4);

            if ($first !== false && ! str_starts_with($first, "\xEF\xBB\xBF")) {
                rewind($handle);
            } elseif ($first !== false) {
                fseek($handle, 3);
            }

            $number = 0;

            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $number++;

                if ($number < $from) {
                    continue;
                }

                if ($to !== null && $number > $to) {
                    return;
                }

                // fgetcsv gives [null] for a blank line.
                yield $number => array_map(fn ($cell) => $cell ?? '', $cells);
            }
        } finally {
            fclose($handle);
        }
    }

    private function stream(): ?XlsxStream
    {
        if (! $this->streamChecked) {
            $this->streamChecked = true;
            $this->stream = XlsxStream::open($this->path);
        }

        return $this->stream;
    }

    private function isCsv(): bool
    {
        return in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), ['csv', 'txt'], true);
    }
}
