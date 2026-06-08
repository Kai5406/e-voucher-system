<?php

namespace Database\Seeders;

use App\Models\District;
use Illuminate\Database\Seeder;

/**
 * Seeds the 28 Malawi districts from `database/data/districts.csv`.
 *
 * Idempotent — `updateOrCreate` keyed on `code`, so re-running on an existing
 * DB updates the vote code / name / sort order in place without churning UUIDs
 * (and without orphaning the FKs that Phase 2 will hang off these rows).
 */
class DistrictsSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/districts.csv');
        if (! is_file($path)) {
            $this->command?->warn("Districts CSV not found at {$path} — skipping.");

            return;
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle); // discard header row
        $imported = 0;

        $sort = 0;
        while (($row = fgetcsv($handle)) !== false) {
            // Columns: S/N, Votecode, DistrictCode, District Name
            if (count($row) < 4) {
                continue;
            }

            $voteCode = trim((string) $row[1]);
            $code = trim((string) $row[2]);
            $name = trim((string) $row[3]);
            if ($code === '' || $name === '') {
                continue;
            }

            District::updateOrCreate(
                ['code' => $code],
                [
                    'vote_code' => $voteCode,
                    'name' => $name,
                    'sort_order' => ++$sort,
                ],
            );
            $imported++;
        }

        fclose($handle);

        $this->command?->info("Districts seeded: {$imported} rows.");
    }
}
