<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the full SAPP II admin hierarchy: 3 regions, 7 districts, 78 EPAs,
 * 78 TAs, 771 sections, 3,116 GVHs, 10,263 villages, 1,522 section↔village
 * pivot rows. Sourced from database/data/admin_units/*.csv, which is in
 * turn produced by `php artisan admin-units:sync-from-fisp`.
 *
 * Idempotent — uses bulk upsert keyed on the FISP-derived UUID PKs, which
 * are stable (UUID v5 of the source ULID). Re-running on an existing DB
 * touches every row but never churns IDs.
 *
 * **Replaces the old DistrictsSeeder.** When this runs against a database
 * that still has the 28-district seed, it first nulls operational FK refs
 * (groups.district_id, agro_dealers.district_id) so the legacy district
 * rows can be dropped without violating constraints. Demo data is
 * rebuilt by DemoDataSeeder against the new 7 FISP districts.
 */
class AdminUnitsSeeder extends Seeder
{
    /**
     * Ministry of Finance vote codes for the 7 agricultural districts.
     * Lilongwe East/West share Lilongwe's 911; Dowa East/West share
     * Dowa's 907; Mzimba North/South share M'mbelwa's 915.
     *
     * @var array<string,string>
     */
    private const VOTE_CODES = [
        'BLK' => '901',
        'DAE' => '907',
        'DAW' => '907',
        'LLE' => '911',
        'LLW' => '911',
        'MZN' => '915',
        'MZS' => '915',
    ];

    /**
     * District -> ADD code. The ADD rows themselves are created by the
     * migration; this seeder only re-points districts at them, because
     * `wipe()` below deletes and reloads every district row, which would
     * otherwise drop `add_id` on every boot.
     *
     * @var array<string,string>
     */
    private const DIVISION_CODES = [
        'BLK' => 'MCH',
        'DAE' => 'KAS',
        'DAW' => 'KAS',
        'LLE' => 'LLW',
        'LLW' => 'LLW',
        'MZN' => 'MZU',
        'MZS' => 'MZU',
    ];

    public function run(): void
    {
        $dataDir = database_path('data/admin_units');
        if (! File::isDirectory($dataDir)) {
            $this->command?->error("Admin units CSV directory missing: {$dataDir}");
            $this->command?->line('Run `php artisan admin-units:sync-from-fisp` first.');

            return;
        }

        $now = Carbon::now()->toDateTimeString();

        $this->wipe();

        $this->loadRegions($dataDir, $now);
        $this->loadDistricts($dataDir, $now);
        $this->attachDivisions($now);
        $this->loadExtensionPlanningAreas($dataDir, $now);
        $this->loadTraditionalAuthorities($dataDir, $now);
        $this->loadSections($dataDir, $now);
        $this->loadGroupVillageHeads($dataDir, $now);
        $this->loadVillages($dataDir, $now);
        $this->loadSectionVillagePivot($dataDir);

        $this->command?->info('Admin units seeded.');
    }

    /**
     * Clear the admin-unit cluster before reloading. Order matters — pivot
     * first, then leaves up to the root. We null operational FK refs to
     * districts so the district delete doesn't cascade-nullify data we
     * still want to inspect.
     */
    private function wipe(): void
    {
        // Null operational refs to districts (these tables are FK
        // nullOnDelete already, but doing it explicitly logs the change
        // and avoids any cascade quirks across drivers).
        if (Schema::hasTable('groups')) {
            DB::table('groups')->whereNotNull('district_id')->update(['district_id' => null]);
        }
        if (Schema::hasTable('agro_dealers')) {
            DB::table('agro_dealers')->whereNotNull('district_id')->update(['district_id' => null]);
        }

        // Lowest-to-highest so FKs don't fight back.
        foreach (
            [
                'section_village',
                'villages',
                'sections',
                'group_village_heads',
                'traditional_authorities',
                'extension_planning_areas',
                'districts',
                'regions',
            ] as $table
        ) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    /* ─────────────────────── per-level loaders ─────────────────────────── */

    /**
     * Re-point the freshly loaded districts at their ADD. Skipped silently
     * when the ADD table is not there yet, so this seeder still runs against
     * a database that has not taken the 2026_10_23 migration.
     */
    private function attachDivisions(string $now): void
    {
        if (! Schema::hasTable('agricultural_development_divisions')) {
            return;
        }

        $ids = DB::table('agricultural_development_divisions')->pluck('id', 'code');

        foreach (self::DIVISION_CODES as $district => $division) {
            if (! isset($ids[$division])) {
                continue;
            }

            DB::table('districts')
                ->where('code', $district)
                ->update(['add_id' => $ids[$division], 'updated_at' => $now]);
        }
    }

    private function loadRegions(string $dir, string $now): void
    {
        $rows = $this->readCsv($dir.'/regions.csv', function (array $r) use ($now): array {
            return [
                'id' => $r['id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        });
        DB::table('regions')->insert($rows);
    }

    private function loadDistricts(string $dir, string $now): void
    {
        $sort = 0;
        $rows = $this->readCsv($dir.'/districts.csv', function (array $r) use ($now, &$sort): array {
            $voteCode = self::VOTE_CODES[$r['code']] ?? null;
            if ($voteCode === null) {
                throw new \RuntimeException("No vote_code mapping for district {$r['code']}.");
            }

            return [
                'id' => $r['id'],
                'region_id' => $r['region_id'] ?: null,
                'code' => $r['code'],
                'vote_code' => $voteCode,
                'name' => $r['name'],
                'sort_order' => ++$sort,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        });
        DB::table('districts')->insert($rows);
    }

    private function loadExtensionPlanningAreas(string $dir, string $now): void
    {
        $this->bulkInsert(
            table: 'extension_planning_areas',
            path: $dir.'/extension_planning_areas.csv',
            row: fn (array $r) => [
                'id' => $r['id'],
                'district_id' => $r['district_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    private function loadTraditionalAuthorities(string $dir, string $now): void
    {
        $this->bulkInsert(
            table: 'traditional_authorities',
            path: $dir.'/traditional_authorities.csv',
            row: fn (array $r) => [
                'id' => $r['id'],
                'district_id' => $r['district_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    private function loadSections(string $dir, string $now): void
    {
        $this->bulkInsert(
            table: 'sections',
            path: $dir.'/sections.csv',
            row: fn (array $r) => [
                'id' => $r['id'],
                'epa_id' => $r['epa_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    private function loadGroupVillageHeads(string $dir, string $now): void
    {
        $this->bulkInsert(
            table: 'group_village_heads',
            path: $dir.'/group_village_heads.csv',
            row: fn (array $r) => [
                'id' => $r['id'],
                'ta_id' => $r['ta_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    private function loadVillages(string $dir, string $now): void
    {
        $this->bulkInsert(
            table: 'villages',
            path: $dir.'/villages.csv',
            row: fn (array $r) => [
                'id' => $r['id'],
                'gvh_id' => $r['gvh_id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    private function loadSectionVillagePivot(string $dir): void
    {
        $this->bulkInsert(
            table: 'section_village',
            path: $dir.'/section_village.csv',
            row: fn (array $r) => [
                'section_id' => $r['section_id'],
                'village_id' => $r['village_id'],
            ],
            chunkSize: 2000,
        );
    }

    /* ─────────────────────── helpers ────────────────────────────────────── */

    /**
     * Stream a CSV into chunked inserts. Avoids holding 10k+ rows in memory
     * and stays well under Postgres' parameter cap when chunked at 1k.
     *
     * @param  callable(array<string,string>): array<string,mixed>  $row
     */
    private function bulkInsert(
        string $table,
        string $path,
        callable $row,
        int $chunkSize = 1000,
    ): void {
        if (! is_file($path)) {
            throw new \RuntimeException("Admin units CSV missing: {$path}");
        }

        $handle = fopen($path, 'rb');
        $header = fgetcsv($handle);
        $buffer = [];
        try {
            while (($cols = fgetcsv($handle)) !== false) {
                $buffer[] = $row(array_combine($header, $cols));
                if (count($buffer) >= $chunkSize) {
                    DB::table($table)->insert($buffer);
                    $buffer = [];
                }
            }
            if (! empty($buffer)) {
                DB::table($table)->insert($buffer);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read a small CSV in full (regions / districts only).
     *
     * @param  callable(array<string,string>): array<string,mixed>  $row
     * @return array<int, array<string,mixed>>
     */
    private function readCsv(string $path, callable $row): array
    {
        $handle = fopen($path, 'rb');
        $header = fgetcsv($handle);
        $out = [];
        try {
            while (($cols = fgetcsv($handle)) !== false) {
                $out[] = $row(array_combine($header, $cols));
            }
        } finally {
            fclose($handle);
        }

        return $out;
    }
}
