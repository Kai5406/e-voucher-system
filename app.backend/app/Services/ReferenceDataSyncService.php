<?php

namespace App\Services;

use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\GroupVillageHead;
use App\Models\Region;
use App\Models\Section;
use App\Models\TraditionalAuthority;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the administrative-unit tree in one payload so a field device can
 * mirror it locally.
 *
 * The cascading lookup endpoints next door are built for a dropdown: give me
 * one district's EPAs, one TA's GVHs. A phone that has to work with no signal
 * needs the opposite — everything, once. Walking the cascade to get there is
 * thousands of round-trips (3k GVHs, 10k villages), which over 2G is not a
 * slow sync, it is a sync that never finishes.
 *
 * Three things keep the payload honest:
 *
 * - **Scope it to a district.** An officer works one district, and the whole
 *   country is ~850 KB gzipped — minutes on 2G. One district is a fraction of
 *   that. Unscoped is still supported, for a supervisor's tablet or a first
 *   cache warm on wifi.
 * - **`since`.** After the first sync the device sends the cursor back and
 *   normally gets an empty delta, or a 304 from the controller's ETag.
 * - **`totals`.** Deletions are the known hole: a row deleted after the
 *   client's cursor leaves nothing to send, and these tables have no soft
 *   deletes. So every response — delta or not — carries the full row count for
 *   the requested scope. A client whose own counts disagree drops `since` and
 *   re-syncs from scratch. Cheap, and it self-heals.
 */
class ReferenceDataSyncService
{
    /**
     * Parent before child, so a client applying the payload top to bottom
     * never references a row it has not stored yet.
     *
     * @var array<string, array{0: class-string, 1: array<int, string>}>
     */
    private const TABLES = [
        'regions' => [Region::class, ['id', 'code', 'name']],
        'districts' => [District::class, ['id', 'region_id', 'code', 'vote_code', 'name', 'sort_order']],
        'epas' => [ExtensionPlanningArea::class, ['id', 'district_id', 'code', 'name']],
        'tas' => [TraditionalAuthority::class, ['id', 'district_id', 'code', 'name']],
        'gvhs' => [GroupVillageHead::class, ['id', 'ta_id', 'code', 'name']],
        'sections' => [Section::class, ['id', 'epa_id', 'code', 'name']],
        'villages' => [Village::class, ['id', 'gvh_id', 'code', 'name']],
    ];

    /**
     * @return array<string, mixed>
     */
    public function build(?CarbonImmutable $since, ?string $districtId = null): array
    {
        // The cursor describes the data, not the clock: it is the newest
        // updated_at in scope. A tree nobody has touched therefore hands back
        // the same cursor every time.
        //
        // Stamping now() instead — which this did — gave every poll its own
        // `?since=`, and because the ETag folds `since` in, no two polls could
        // ever produce the same fingerprint. The 304 branch was unreachable for
        // any handset that had synced even once, which is every handset in the
        // field: each poll re-downloaded a delta it already held.
        //
        // Read before the tables, never after. A row written while we are still
        // querying carries an updated_at at or past this value, and the window
        // below is inclusive, so the next delta picks it up rather than
        // stepping over it.
        $cursor = $this->newestTouch($districtId);
        $full = $since === null;

        $data = [];
        foreach (self::TABLES as $key => [$model, $columns]) {
            $query = $this->scopedQuery($key, $districtId)->orderBy('id');
            if (! $full) {
                // `>=`, not `>`. Laravel's timestamps() columns are
                // second-precision, so a row edited in the same second the
                // previous cursor was stamped compares equal to it — with `>`
                // that edit is dropped and never sent again. `>=` re-sends the
                // boundary second's rows instead, which costs a handful of rows
                // and is harmless: the client upserts by id.
                $query->where('updated_at', '>=', $since);
            }
            $data[$key] = $query->get($columns)->map->only($columns)->all();
        }

        // The section-village pivot has no id and no timestamps, so it cannot
        // take part in a delta at all. It rides along on full syncs only; its
        // count in `totals` is what tells a client its copy has gone stale.
        $data['section_village'] = $full ? $this->pivotRows($districtId) : [];

        return [
            'full' => $full,
            'since' => $since?->toIso8601String(),
            'district_id' => $districtId,
            // Hand this straight back as `?since=` next time. Null when the
            // scope holds no rows at all: there is nothing to be newer than, so
            // the client stays on the full path, which is free when it is empty.
            'cursor' => $cursor?->toIso8601String(),
            'totals' => $this->totals($districtId),
            'counts' => array_map(fn (array $rows): int => count($rows), $data),
            'data' => $data,
        ];
    }

    /**
     * The newest `updated_at` anywhere in the scope, or null if it is empty.
     *
     * This is the whole tree's mtime: the one value that is stable while the
     * data is stable, which is what makes a repeatable `?since=` — and so a
     * 304 — possible at all.
     */
    private function newestTouch(?string $districtId = null): ?CarbonImmutable
    {
        $newest = null;

        foreach (array_keys(self::TABLES) as $key) {
            $touched = $this->scopedQuery($key, $districtId)->max('updated_at');
            if ($touched !== null && ($newest === null || $touched > $newest)) {
                $newest = $touched;
            }
        }

        return $newest === null ? null : CarbonImmutable::parse($newest);
    }

    /**
     * Full row counts for the scope, regardless of the `since` window — this is
     * the client's drift check, and the only way a delete reaches it.
     *
     * @return array<string, int>
     */
    public function totals(?string $districtId = null): array
    {
        $totals = [];
        foreach (array_keys(self::TABLES) as $key) {
            $totals[$key] = $this->scopedQuery($key, $districtId)->count();
        }
        $totals['section_village'] = $this->pivotQuery($districtId)->count();

        return $totals;
    }

    /**
     * Identifies the state of the tree for an ETag.
     *
     * Count plus newest updated_at, per table. An edit moves the timestamp; an
     * insert or a delete moves the count. A delete-then-insert of equal size
     * cannot leave both unchanged, because the insert stamps a fresh
     * updated_at.
     *
     * `since` and the district are folded in: the same tree yields a different
     * payload for a different window or a different scope.
     */
    public function fingerprint(?CarbonImmutable $since, ?string $districtId = null): string
    {
        $parts = [
            'since='.($since?->toIso8601String() ?? 'full'),
            'district='.($districtId ?? 'all'),
        ];

        $newest = null;
        foreach (array_keys(self::TABLES) as $key) {
            $touched = $this->scopedQuery($key, $districtId)->max('updated_at');
            $parts[] = sprintf(
                '%s=%d@%s',
                $key,
                $this->scopedQuery($key, $districtId)->count(),
                (string) ($touched ?? '-'),
            );
            if ($touched !== null && ($newest === null || $touched > $newest)) {
                $newest = $touched;
            }
        }
        $parts[] = 'section_village='.$this->pivotQuery($districtId)->count();

        // These columns are second-precision (Laravel's timestamps() default),
        // which leaves a hole: an edit landing in the same second as the newest
        // row we already counted moves neither the count nor the max. The
        // fingerprint would be identical, the client would get a 304, and that
        // edit would never reach it — silently, for good.
        //
        // So while the data is still hot — anything written in roughly the last
        // second — refuse to produce a repeatable fingerprint. The client gets
        // a real body now and a fresh ETag it cannot match again, so its next
        // poll is guaranteed to re-read rather than assume. The cost is one
        // extra payload after each edit; the alternative is losing the edit.
        if ($newest !== null && CarbonImmutable::parse($newest)->gte(CarbonImmutable::now()->subSeconds(2))) {
            $parts[] = 'volatile='.hrtime(true);
        }

        return substr(hash('sha256', implode('|', $parts)), 0, 32);
    }

    /**
     * @return array<int, array{section_id: string, village_id: string}>
     */
    private function pivotRows(?string $districtId): array
    {
        return $this->pivotQuery($districtId)
            ->orderBy('section_id')
            ->orderBy('village_id')
            ->get(['section_id', 'village_id'])
            ->map(fn (object $row): array => [
                'section_id' => $row->section_id,
                'village_id' => $row->village_id,
            ])
            ->all();
    }

    /**
     * One table's query, narrowed to a district when one was asked for.
     *
     * The deep levels are reached by subquery rather than by joining, so each
     * table still returns its own columns and nothing has to be de-duplicated.
     */
    private function scopedQuery(string $key, ?string $districtId): Builder
    {
        [$model] = self::TABLES[$key];
        /** @var Builder $query */
        $query = $model::query();

        if ($districtId === null) {
            return $query;
        }

        return match ($key) {
            // Three rows nationally — always sent whole, so a scoped mirror can
            // still resolve its district's region.
            'regions' => $query,
            'districts' => $query->whereKey($districtId),
            'epas', 'tas' => $query->where('district_id', $districtId),
            'gvhs' => $query->whereIn('ta_id', $this->taIds($districtId)),
            'sections' => $query->whereIn('epa_id', $this->epaIds($districtId)),
            'villages' => $query->whereIn('gvh_id', $this->gvhIds($districtId)),
            default => $query,
        };
    }

    private function pivotQuery(?string $districtId): QueryBuilder
    {
        $query = DB::table('section_village');

        if ($districtId === null) {
            return $query;
        }

        return $query->whereIn(
            'section_id',
            Section::query()->whereIn('epa_id', $this->epaIds($districtId))->select('id'),
        );
    }

    private function epaIds(string $districtId): Builder
    {
        return ExtensionPlanningArea::query()->where('district_id', $districtId)->select('id');
    }

    private function taIds(string $districtId): Builder
    {
        return TraditionalAuthority::query()->where('district_id', $districtId)->select('id');
    }

    private function gvhIds(string $districtId): Builder
    {
        return GroupVillageHead::query()->whereIn('ta_id', $this->taIds($districtId))->select('id');
    }
}
