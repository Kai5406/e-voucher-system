<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\Season;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AllocationStatusService
{
    public const FULL = 'FULL';

    public const PARTIAL = 'PARTIAL';

    public const NONE = 'NONE';

    /**
     * Compute FULL/PARTIAL/NONE per farmer for the **active** season:
     *  - Both FERTILIZER and SEEDS covered (directly or via a COMBO) → FULL
     *  - Exactly one of the two covered → PARTIAL
     *  - Neither covered → NONE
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

        if (! $activeSeasonId || empty($farmerIds)) {
            return collect($farmerIds)->mapWithKeys(fn (string $id) => [$id => self::NONE])->all();
        }

        $rows = DB::table('vouchers')
            ->whereIn('farmer_id', $farmerIds)
            ->where('season_id', $activeSeasonId)
            ->whereIn('status', VoucherEligibilityService::ACTIVE_STATUSES)
            ->get(['farmer_id', 'package_type']);

        $covered = [];
        foreach ($rows as $row) {
            $covered[$row->farmer_id] ??= ['FERTILIZER' => false, 'SEEDS' => false];
            if ($row->package_type === 'COMBO') {
                $covered[$row->farmer_id]['FERTILIZER'] = true;
                $covered[$row->farmer_id]['SEEDS'] = true;
            } elseif ($row->package_type === 'FERTILIZER' || $row->package_type === 'SEEDS') {
                $covered[$row->farmer_id][$row->package_type] = true;
            }
        }

        $statuses = [];
        foreach ($farmerIds as $farmerId) {
            $row = $covered[$farmerId] ?? ['FERTILIZER' => false, 'SEEDS' => false];
            $statuses[$farmerId] = match (true) {
                $row['FERTILIZER'] && $row['SEEDS'] => self::FULL,
                $row['FERTILIZER'] || $row['SEEDS'] => self::PARTIAL,
                default => self::NONE,
            };
        }

        return $statuses;
    }
}
