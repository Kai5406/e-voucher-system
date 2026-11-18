<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\Package;
use App\Models\Season;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Collection;

class AllocationStatusService
{
    public const FULL = 'FULL';

    public const PARTIAL = 'PARTIAL';

    public const NONE = 'NONE';

    /**
     * Compute FULL/PARTIAL/NONE per farmer for the **active** season:
     *  - Every axis the season offers is covered by a live voucher → FULL
     *  - Some are, some are not → PARTIAL
     *  - No live voucher at all → NONE
     *
     * "What the season offers" is the union of what its active packages cover.
     * A season with fertilizer and seeds packages calls a farmer with both
     * FULL; the day a pesticides package is added, that same farmer is PARTIAL
     * until they get it. That is the point of the status — it says who is
     * still owed something this season.
     *
     * One query for the whole batch — safe for list endpoints.
     *
     * @param  Collection<int, Farmer>  $farmers
     * @return array<string, string> Map of farmer_id → status
     */
    public function statusesFor(Collection $farmers): array
    {
        $activeSeasonId = Season::query()->where('is_active', true)->value('id');
        $farmerIds = $farmers->pluck('id')->all();
        $none = collect($farmerIds)->mapWithKeys(fn (string $id) => [$id => self::NONE])->all();

        if (! $activeSeasonId || empty($farmerIds)) {
            return $none;
        }

        $offered = $this->axesOffered($activeSeasonId);
        if ($offered === []) {
            return $none;
        }

        $columns = array_map(Package::coverageColumn(...), Package::AXES);
        $rows = Tenancy::table('vouchers')
            ->whereIn('farmer_id', $farmerIds)
            ->where('season_id', $activeSeasonId)
            ->whereIn('status', VoucherEligibilityService::ACTIVE_STATUSES)
            ->get(['farmer_id', ...$columns]);

        $covered = [];
        foreach ($rows as $row) {
            $covered[$row->farmer_id] ??= [];
            foreach (Package::AXES as $axis) {
                if ($row->{Package::coverageColumn($axis)}) {
                    $covered[$row->farmer_id][$axis] = true;
                }
            }
        }

        $statuses = [];
        foreach ($farmerIds as $farmerId) {
            if (! isset($covered[$farmerId])) {
                $statuses[$farmerId] = self::NONE;

                continue;
            }

            $missing = array_diff($offered, array_keys($covered[$farmerId]));
            $statuses[$farmerId] = $missing === [] ? self::FULL : self::PARTIAL;
        }

        return $statuses;
    }

    /**
     * The axes a farmer can be issued this season: whatever its active
     * packages cover, between them.
     *
     * @return list<string>
     */
    public function axesOffered(string $seasonId): array
    {
        $packages = Tenancy::table('packages')
            ->where('season_id', $seasonId)
            ->where('is_active', true)
            ->get(array_map(Package::coverageColumn(...), Package::AXES));

        return array_values(array_filter(
            Package::AXES,
            fn (string $axis): bool => $packages->contains(fn ($p): bool => (bool) $p->{Package::coverageColumn($axis)}),
        ));
    }
}
