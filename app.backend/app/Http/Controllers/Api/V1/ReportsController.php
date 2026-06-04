<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Models\Season;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reports are deliberately narrow: one endpoint per question. Each returns a
 * focused payload (a few headline numbers + a table of rows) that a single
 * frontend report page can render without composing data from elsewhere.
 *
 * No analytics caching, no time-series aggregation — that's a later concern.
 * These are point-in-time snapshots over the live operational tables.
 */
class ReportsController extends Controller
{
    /**
     * Programme reach by district: groups, farmers, vouchers issued + redeemed.
     */
    public function districtReach(): JsonResponse
    {
        $rows = DB::table('groups')
            ->leftJoin('farmers', 'farmers.group_id', '=', 'groups.id')
            ->leftJoin('vouchers', 'vouchers.farmer_id', '=', 'farmers.id')
            ->select('groups.district')
            ->selectRaw('COUNT(DISTINCT groups.id) as groups_count')
            ->selectRaw('COUNT(DISTINCT farmers.id) as farmers_count')
            ->selectRaw("COUNT(DISTINCT CASE WHEN vouchers.status IN ('ISSUED', 'REDEEMED') THEN vouchers.id END) as issued")
            ->selectRaw("COUNT(DISTINCT CASE WHEN vouchers.status = 'REDEEMED' THEN vouchers.id END) as redeemed")
            ->groupBy('groups.district')
            ->orderBy('groups.district')
            ->get()
            ->map(fn ($row) => [
                'district' => (string) $row->district,
                'groups' => (int) $row->groups_count,
                'farmers' => (int) $row->farmers_count,
                'issued' => (int) $row->issued,
                'redeemed' => (int) $row->redeemed,
                'redemption_rate' => $row->issued > 0
                    ? (int) round(($row->redeemed / $row->issued) * 100)
                    : 0,
            ])
            ->values();

        $totals = [
            'districts' => $rows->count(),
            'farmers' => (int) $rows->sum('farmers'),
            'issued' => (int) $rows->sum('issued'),
            'redeemed' => (int) $rows->sum('redeemed'),
        ];
        $totals['redemption_rate'] = $totals['issued'] > 0
            ? (int) round(($totals['redeemed'] / $totals['issued']) * 100)
            : 0;

        // Highest-reach district by farmer count (for the headline sentence).
        $leading = $rows->sortByDesc('farmers')->first();

        return response()->json([
            'data' => [
                'totals' => $totals,
                'leading' => $leading,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Voucher funnel: Registered → Validated → Issued → Redeemed.
     * Optional season_id and package_type filters.
     */
    public function voucherFunnel(Request $request): JsonResponse
    {
        $seasonId = $request->query('season_id');
        $packageType = $request->query('package_type');

        $voucherFilter = function ($q) use ($seasonId, $packageType): void {
            if ($seasonId) {
                $q->where('season_id', $seasonId);
            }
            if ($packageType) {
                $q->where('package_type', $packageType);
            }
        };

        // Registered + validated counts respect the season filter only when given
        // (a farmer is registered without season context). When no season is
        // selected we treat "registered" as the full farmer count.
        $registered = (int) Farmer::query()->count();
        $validated = (int) Farmer::query()->where('validation_status', 'VALIDATED')->count();

        $issuedQ = DB::table('vouchers')->whereIn('status', ['ISSUED', 'REDEEMED']);
        $voucherFilter($issuedQ);
        $issued = (int) $issuedQ->count();

        $redeemedQ = DB::table('vouchers')->where('status', 'REDEEMED');
        $voucherFilter($redeemedQ);
        $redeemed = (int) $redeemedQ->count();

        $stages = [
            ['key' => 'registered', 'label' => 'Registered', 'count' => $registered],
            ['key' => 'validated', 'label' => 'Validated', 'count' => $validated],
            ['key' => 'issued', 'label' => 'Vouchers issued', 'count' => $issued],
            ['key' => 'redeemed', 'label' => 'Redeemed', 'count' => $redeemed],
        ];

        // Per-package breakdown (within the season filter when given).
        $byType = DB::table('vouchers')
            ->whereIn('status', ['ISSUED', 'REDEEMED'])
            ->when($seasonId, fn ($q) => $q->where('season_id', $seasonId))
            ->select('package_type')
            ->selectRaw('COUNT(*) as issued')
            ->selectRaw("COUNT(CASE WHEN status = 'REDEEMED' THEN 1 END) as redeemed")
            ->groupBy('package_type')
            ->get()
            ->map(fn ($row) => [
                'package_type' => (string) $row->package_type,
                'issued' => (int) $row->issued,
                'redeemed' => (int) $row->redeemed,
                'redemption_rate' => $row->issued > 0
                    ? (int) round(($row->redeemed / $row->issued) * 100)
                    : 0,
            ])
            ->values();

        // Filter options for the UI.
        $seasons = Season::query()->orderBy('year', 'desc')->get(['id', 'name', 'is_active'])
            ->map(fn ($s) => [
                'id' => (string) $s->id,
                'name' => (string) $s->name,
                'is_active' => (bool) $s->is_active,
            ])
            ->values();

        return response()->json([
            'data' => [
                'stages' => $stages,
                'by_package_type' => $byType,
                'filters' => [
                    'seasons' => $seasons,
                    'package_types' => ['FERTILIZER', 'SEEDS', 'COMBO'],
                    'selected' => [
                        'season_id' => $seasonId ? (string) $seasonId : null,
                        'package_type' => $packageType ? (string) $packageType : null,
                    ],
                ],
            ],
        ]);
    }

    /**
     * Dealer scorecard: ranked redemption volume per dealer with activity dates.
     */
    public function dealerScorecard(): JsonResponse
    {
        $rows = DB::table('agro_dealers')
            ->leftJoin('redemptions', 'redemptions.agro_dealer_id', '=', 'agro_dealers.id')
            ->select(
                'agro_dealers.id',
                'agro_dealers.shop_name',
                'agro_dealers.shop_code',
                'agro_dealers.district',
                'agro_dealers.accreditation_status',
            )
            ->selectRaw('COUNT(redemptions.id) as redemptions_count')
            ->selectRaw('MIN(redemptions.redeemed_at) as first_redemption')
            ->selectRaw('MAX(redemptions.redeemed_at) as last_redemption')
            ->groupBy(
                'agro_dealers.id',
                'agro_dealers.shop_name',
                'agro_dealers.shop_code',
                'agro_dealers.district',
                'agro_dealers.accreditation_status',
            )
            ->orderByDesc('redemptions_count')
            ->orderBy('agro_dealers.shop_name')
            ->get()
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'shop_name' => (string) $row->shop_name,
                'shop_code' => (string) $row->shop_code,
                'district' => (string) $row->district,
                'accreditation_status' => (string) $row->accreditation_status,
                'redemptions' => (int) $row->redemptions_count,
                'first_redemption' => $row->first_redemption,
                'last_redemption' => $row->last_redemption,
            ])
            ->values();

        $total = (int) $rows->sum('redemptions');
        $top = $rows->first();

        return response()->json([
            'data' => [
                'totals' => [
                    'dealers' => $rows->count(),
                    'redemptions' => $total,
                ],
                'top' => $total > 0 ? $top : null,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Validation pipeline per district: pending / validated / rejected / deregistered.
     */
    public function validationPipeline(): JsonResponse
    {
        $rows = DB::table('farmers')
            ->join('groups', 'groups.id', '=', 'farmers.group_id')
            ->select('groups.district')
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'PENDING' THEN 1 END) as pending")
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'VALIDATED' THEN 1 END) as validated")
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'REJECTED' THEN 1 END) as rejected")
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'DEREGISTERED' THEN 1 END) as deregistered")
            ->groupBy('groups.district')
            ->orderBy('groups.district')
            ->get()
            ->map(fn ($row) => [
                'district' => (string) $row->district,
                'pending' => (int) $row->pending,
                'validated' => (int) $row->validated,
                'rejected' => (int) $row->rejected,
                'deregistered' => (int) $row->deregistered,
                'total' => (int) ($row->pending + $row->validated + $row->rejected + $row->deregistered),
            ])
            ->values();

        $totals = [
            'pending' => (int) $rows->sum('pending'),
            'validated' => (int) $rows->sum('validated'),
            'rejected' => (int) $rows->sum('rejected'),
            'deregistered' => (int) $rows->sum('deregistered'),
        ];
        $totals['total'] = $totals['pending'] + $totals['validated'] + $totals['rejected'] + $totals['deregistered'];

        return response()->json([
            'data' => [
                'totals' => $totals,
                'rows' => $rows,
            ],
        ]);
    }
}
