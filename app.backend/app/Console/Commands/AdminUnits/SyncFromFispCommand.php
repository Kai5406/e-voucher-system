<?php

namespace App\Console\Commands\AdminUnits;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

#[Signature('admin-units:sync-from-fisp {--out= : Override the output directory}')]
#[Description('One-shot sync of the Region/District/EPA/TA/GVH/Village/Section taxonomy from the FISP registration DB. Filters to the 7 in-scope districts, cleans the data, maps source ULIDs to stable UUIDs, and writes 8 CSVs under database/data/admin_units/. Does NOT touch the application database — only refreshes the seeder source files.')]
class SyncFromFispCommand extends Command
{
    /**
     * District codes we're keeping. Anything outside this set is dropped at
     * every level (defensive — the FK chain already implies this).
     *
     * @var array<int,string>
     */
    private const TARGET_DISTRICTS = ['BLK', 'LLE', 'LLW', 'DAE', 'DAW', 'MZN', 'MZS'];

    /**
     * Fixed namespace for deterministic UUID v5 mapping of source ULIDs.
     * Never change this — every existing seeded row depends on it.
     */
    private const UUID_NAMESPACE = '9c2e9e6e-3a8c-4d2f-8b7e-7c0a3a4b5d2f';

    public function handle(): int
    {
        $outDir = $this->option('out')
            ?: database_path('data/admin_units');

        if (! File::isDirectory($outDir)) {
            File::makeDirectory($outDir, 0o755, recursive: true);
        }

        $this->info("Output directory: {$outDir}");
        $this->newLine();

        try {
            DB::connection('fisp')->getPdo();
        } catch (\Throwable $e) {
            $this->error('Could not connect to the "fisp" DB connection.');
            $this->line("  Reason: {$e->getMessage()}");
            $this->line('  Check FISP_DB_DATABASE in .env and config/database.php.');

            return self::FAILURE;
        }

        $regions = $this->exportRegions($outDir);
        $districts = $this->exportDistricts($outDir, $regions);
        $epas = $this->exportEpas($outDir, $districts);
        $tas = $this->exportTas($outDir, $districts);
        $sections = $this->exportSections($outDir, $epas);
        $gvhs = $this->exportGvhs($outDir, $tas);
        $villages = $this->exportVillages($outDir, $gvhs);
        $this->exportSectionVillage($outDir, $sections, $villages);

        $this->newLine();
        $this->info('Done. CSVs written to '.$outDir);
        $this->line('Next: run `php artisan db:seed --class=AdminUnitsSeeder`.');

        return self::SUCCESS;
    }

    /* ───────────────────────── per-level exporters ─────────────────────── */

    /** @return Collection<string,string> map of source ulid → target uuid */
    private function exportRegions(string $outDir): Collection
    {
        // Only regions referenced by an in-scope district.
        $rows = DB::connection('fisp')->table('regions as r')
            ->join('districts as d', 'd.region_ulid', '=', 'r.ulid')
            ->whereIn('d.code', self::TARGET_DISTRICTS)
            ->distinct()
            ->orderBy('r.code')
            ->get(['r.ulid', 'r.code', 'r.name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'regions.csv',
            header: ['id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('regions', $rows->count());

        return $map;
    }

    private function exportDistricts(string $outDir, Collection $regionMap): Collection
    {
        $rows = DB::connection('fisp')->table('districts')
            ->whereIn('code', self::TARGET_DISTRICTS)
            ->whereNotNull('region_ulid')
            ->orderBy('code')
            ->get(['ulid', 'region_ulid', 'code', 'name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'districts.csv',
            header: ['id', 'region_id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $regionMap[$row->region_ulid] ?? '',
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('districts', $rows->count());

        return $map;
    }

    private function exportEpas(string $outDir, Collection $districtMap): Collection
    {
        $rows = DB::connection('fisp')->table('extension_planning_areas as e')
            ->join('districts as d', 'd.ulid', '=', 'e.district_ulid')
            ->whereIn('d.code', self::TARGET_DISTRICTS)
            ->orderBy('e.code')
            ->get(['e.ulid', 'e.district_ulid', 'e.code', 'e.name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'extension_planning_areas.csv',
            header: ['id', 'district_id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $districtMap[$row->district_ulid] ?? '',
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('extension_planning_areas', $rows->count());

        return $map;
    }

    private function exportTas(string $outDir, Collection $districtMap): Collection
    {
        $rows = DB::connection('fisp')->table('traditional_authorities as t')
            ->join('districts as d', 'd.ulid', '=', 't.district_ulid')
            ->whereIn('d.code', self::TARGET_DISTRICTS)
            ->orderBy('t.code')
            ->get(['t.ulid', 't.district_ulid', 't.code', 't.name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'traditional_authorities.csv',
            header: ['id', 'district_id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $districtMap[$row->district_ulid] ?? '',
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('traditional_authorities', $rows->count());

        return $map;
    }

    private function exportSections(string $outDir, Collection $epaMap): Collection
    {
        $rows = DB::connection('fisp')->table('sections as s')
            ->join('extension_planning_areas as e', 'e.ulid', '=', 's.epa_ulid')
            ->join('districts as d', 'd.ulid', '=', 'e.district_ulid')
            ->whereIn('d.code', self::TARGET_DISTRICTS)
            ->orderBy('s.code')
            ->get(['s.ulid', 's.epa_ulid', 's.code', 's.name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'sections.csv',
            header: ['id', 'epa_id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $epaMap[$row->epa_ulid] ?? '',
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('sections', $rows->count());

        return $map;
    }

    private function exportGvhs(string $outDir, Collection $taMap): Collection
    {
        $rows = DB::connection('fisp')->table('group_village_heads as g')
            ->join('traditional_authorities as t', 't.ulid', '=', 'g.ta_ulid')
            ->join('districts as d', 'd.ulid', '=', 't.district_ulid')
            ->whereIn('d.code', self::TARGET_DISTRICTS)
            ->orderBy('g.code')
            ->get(['g.ulid', 'g.ta_ulid', 'g.code', 'g.name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'group_village_heads.csv',
            header: ['id', 'ta_id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $taMap[$row->ta_ulid] ?? '',
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('group_village_heads', $rows->count());

        return $map;
    }

    private function exportVillages(string $outDir, Collection $gvhMap): Collection
    {
        $rows = DB::connection('fisp')->table('villages as v')
            ->join('group_village_heads as g', 'g.ulid', '=', 'v.gvh_ulid')
            ->join('traditional_authorities as t', 't.ulid', '=', 'g.ta_ulid')
            ->join('districts as d', 'd.ulid', '=', 't.district_ulid')
            ->whereIn('d.code', self::TARGET_DISTRICTS)
            ->orderBy('v.code')
            ->get(['v.ulid', 'v.gvh_ulid', 'v.code', 'v.name']);

        $map = $this->writeCsv(
            outDir: $outDir,
            file: 'villages.csv',
            header: ['id', 'gvh_id', 'code', 'name'],
            source: $rows,
            transform: fn (object $row) => [
                $this->uuidFor($row->ulid),
                $gvhMap[$row->gvh_ulid] ?? '',
                $this->cleanCode($row->code),
                $this->cleanName($row->name),
            ],
            mapKey: 'ulid',
        );

        $this->reportLevel('villages', $rows->count());

        return $map;
    }

    private function exportSectionVillage(
        string $outDir,
        Collection $sectionMap,
        Collection $villageMap,
    ): void {
        $sectionUlids = array_keys($sectionMap->all());
        $villageUlids = array_keys($villageMap->all());

        $rows = DB::connection('fisp')->table('section_villages')
            ->whereIn('section_ulid', $sectionUlids)
            ->whereIn('village_ulid', $villageUlids)
            ->orderBy('section_ulid')
            ->orderBy('village_ulid')
            ->get();

        $path = $outDir.DIRECTORY_SEPARATOR.'section_village.csv';
        $handle = fopen($path, 'wb');
        fputcsv($handle, ['section_id', 'village_id']);

        $written = 0;
        foreach ($rows as $row) {
            $sectionUuid = $sectionMap[$row->section_ulid] ?? null;
            $villageUuid = $villageMap[$row->village_ulid] ?? null;
            if (! $sectionUuid || ! $villageUuid) {
                continue; // defensive — pivot row references an orphan
            }
            fputcsv($handle, [$sectionUuid, $villageUuid]);
            $written++;
        }
        fclose($handle);

        $this->reportLevel('section_village', $written);
    }

    /* ───────────────────────── helpers ─────────────────────────────────── */

    /**
     * Generic CSV writer. Returns a [sourceUlid => targetUuid] map so the
     * next level can resolve its parent FK.
     *
     * @param  Collection<int,object>  $source
     * @param  array<int,string>  $header
     * @return Collection<string,string>
     */
    private function writeCsv(
        string $outDir,
        string $file,
        array $header,
        Collection $source,
        \Closure $transform,
        string $mapKey,
    ): Collection {
        $path = $outDir.DIRECTORY_SEPARATOR.$file;
        $handle = fopen($path, 'wb');
        fputcsv($handle, $header);

        $map = collect();
        foreach ($source as $row) {
            $cols = $transform($row);
            // First column of the output is the UUID; key it back to the
            // source ULID so child levels can resolve their FK.
            $map[$row->{$mapKey}] = $cols[0];
            fputcsv($handle, $cols);
        }
        fclose($handle);

        return $map;
    }

    private function reportLevel(string $level, int $count): void
    {
        $this->line(sprintf('  %-30s  %6d rows', $level, $count));
    }

    /**
     * UUID v5 of the source ULID, scoped under a fixed namespace. Same input
     * always yields the same output — re-running the sync is idempotent and
     * stays stable across deploys.
     */
    private function uuidFor(string $sourceUlid): string
    {
        return Uuid::uuid5(self::UUID_NAMESPACE, $sourceUlid)->toString();
    }

    private function cleanCode(?string $code): string
    {
        return Str::upper(trim((string) $code));
    }

    /**
     * Normalize whitespace in a name. We do NOT auto-title-case — many
     * legitimate names have meaningful casing (e.g. "STA Phimbi", "TA-…"
     * abbreviations) and FISP has them right in the vast majority of cases.
     * The one known offender ("Mzimba south") is dropped by the upper-case
     * code filter, since only the canonical `MZS` row matches.
     */
    private function cleanName(?string $name): string
    {
        return Str::squish((string) $name);
    }
}
