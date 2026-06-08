<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams an Eloquent query as a CSV download. Iterates the result via
 * `cursor()` so very large exports don't load every row into memory.
 *
 * Usage:
 *   $exporter->stream($query, [
 *       'Code'  => fn (Farmer $f) => $f->farmer_code,
 *       'Name'  => fn (Farmer $f) => $f->full_name,
 *       'Group' => fn (Farmer $f) => $f->group?->name,
 *   ], 'farmers-2026-06-05');
 */
class CsvExporter
{
    /**
     * @param  Builder<Model>  $query  Pre-filtered + eager-loaded query.
     * @param  array<string, Closure(Model): mixed>  $columns  headerLabel => fn(model) => value
     * @param  string  $filename  Without extension.
     */
    public function stream(Builder $query, array $columns, string $filename): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="%s.csv"', $filename),
            'Cache-Control' => 'no-store, no-cache',
        ];

        return response()->streamDownload(function () use ($query, $columns): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel correctly interprets diacritics in district / name fields.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_keys($columns));

            foreach ($query->cursor() as $row) {
                $line = [];
                foreach ($columns as $cb) {
                    $line[] = $this->normalize($cb($row));
                }
                fputcsv($out, $line);
            }

            fclose($out);
        }, $filename.'.csv', $headers);
    }

    private function normalize(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
