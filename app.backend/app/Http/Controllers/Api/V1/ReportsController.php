<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Models\Package;
use App\Models\Season;
use App\Support\Tenancy\Tenancy;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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
     * Districts come from the reference table now, joined via `groups.district_id`.
     */
    public function districtReach(): JsonResponse
    {
        $rows = Tenancy::table('groups')
            ->join('districts', 'districts.id', '=', 'groups.district_id')
            ->leftJoin('farmers', 'farmers.group_id', '=', 'groups.id')
            ->leftJoin('vouchers', 'vouchers.farmer_id', '=', 'farmers.id')
            ->select('districts.name as district', 'districts.code as district_code', 'districts.vote_code')
            ->selectRaw('COUNT(DISTINCT groups.id) as groups_count')
            ->selectRaw('COUNT(DISTINCT farmers.id) as farmers_count')
            ->selectRaw("COUNT(DISTINCT CASE WHEN vouchers.status IN ('ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED') THEN vouchers.id END) as issued")
            ->selectRaw("COUNT(DISTINCT CASE WHEN vouchers.status = 'REDEEMED' THEN vouchers.id END) as redeemed")
            ->groupBy('districts.name', 'districts.code', 'districts.vote_code')
            ->orderBy('districts.name')
            ->get()
            ->map(fn ($row) => [
                'district' => (string) $row->district,
                'district_code' => (string) $row->district_code,
                'vote_code' => (string) $row->vote_code,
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

        $issuedQ = Tenancy::table('vouchers')->whereIn('status', ['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED']);
        $voucherFilter($issuedQ);
        $issued = (int) $issuedQ->count();

        $redeemedQ = Tenancy::table('vouchers')->where('status', 'REDEEMED');
        $voucherFilter($redeemedQ);
        $redeemed = (int) $redeemedQ->count();

        $partialQ = Tenancy::table('vouchers')->where('status', 'PARTIALLY_REDEEMED');
        $voucherFilter($partialQ);
        $partial = (int) $partialQ->count();

        $stages = [
            ['key' => 'registered', 'label' => 'Registered', 'count' => $registered],
            ['key' => 'validated', 'label' => 'Validated', 'count' => $validated],
            ['key' => 'issued', 'label' => 'Vouchers issued', 'count' => $issued],
            ['key' => 'partially_redeemed', 'label' => 'Partly collected', 'count' => $partial],
            ['key' => 'redeemed', 'label' => 'Redeemed', 'count' => $redeemed],
        ];

        // Per-package breakdown (within the season filter when given).
        $byType = Tenancy::table('vouchers')
            ->whereIn('status', ['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED'])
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
                    'package_types' => Package::TYPES,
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
        $rows = Tenancy::table('agro_dealers')
            ->leftJoin('districts', 'districts.id', '=', 'agro_dealers.district_id')
            ->leftJoin('redemptions', 'redemptions.agro_dealer_id', '=', 'agro_dealers.id')
            ->select(
                'agro_dealers.id',
                'agro_dealers.shop_name',
                'agro_dealers.shop_code',
                'districts.name as district',
                'agro_dealers.accreditation_status',
            )
            // One redemption row is one input handed over, so a dealer's
            // volume is two numbers: transactions and vouchers served.
            ->selectRaw('COUNT(redemptions.id) as redemptions_count')
            ->selectRaw('COUNT(DISTINCT redemptions.voucher_id) as vouchers_count')
            ->selectRaw('MIN(redemptions.redeemed_at) as first_redemption')
            ->selectRaw('MAX(redemptions.redeemed_at) as last_redemption')
            ->groupBy(
                'agro_dealers.id',
                'agro_dealers.shop_name',
                'agro_dealers.shop_code',
                'districts.name',
                'agro_dealers.accreditation_status',
            )
            ->orderByDesc('redemptions_count')
            ->orderBy('agro_dealers.shop_name')
            ->get()
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'shop_name' => (string) $row->shop_name,
                'shop_code' => (string) $row->shop_code,
                'district' => (string) ($row->district ?? ''),
                'accreditation_status' => (string) $row->accreditation_status,
                'redemptions' => (int) $row->redemptions_count,
                'vouchers' => (int) $row->vouchers_count,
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
                    'vouchers' => (int) $rows->sum('vouchers'),
                ],
                'top' => $total > 0 ? $top : null,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Build the standard PDF metadata block (generated timestamp + user).
     *
     * @return array{generated_at: string, generated_by: string}
     */
    private function pdfMeta(Request $request): array
    {
        return [
            // Local time, not UTC. The app stores in UTC and must keep doing
            // so; a report somebody prints has to agree with the clock on
            // their wall. See `app.display_timezone`.
            'generated_at' => now()->timezone(config('app.display_timezone'))->format('d M Y H:i'),
            'generated_by' => $request->user()?->name ?? 'system',
        ];
    }

    private function pdfFilename(string $slug): string
    {
        return sprintf('%s-%s.pdf', $slug, now()->format('Y-m-d'));
    }

    /**
     * Headline-only PDF for the District Reach report — KPIs + top districts.
     */
    public function exportDistrictReachPdf(Request $request): Response
    {
        $payload = $this->districtReach()->getData(true)['data'];
        $rows = collect($payload['rows']);
        $totals = $payload['totals'];
        $leading = $payload['leading'];

        $headline = $leading && $leading['farmers'] > 0
            ? sprintf(
                '%s farmers reached across %d districts — %s leads with %s registered.',
                number_format($totals['farmers']),
                $totals['districts'],
                $leading['district'],
                number_format($leading['farmers']),
            )
            : 'No farmers registered yet across any district.';

        $subhead = sprintf(
            '%s vouchers issued · %s redeemed · %d%% overall redemption rate.',
            number_format($totals['issued']),
            number_format($totals['redeemed']),
            $totals['redemption_rate'],
        );

        $leadingRows = $rows->sortByDesc('farmers')->take(8)->values()->all();
        $trailingRows = $rows
            ->filter(fn ($r) => $r['issued'] > 0 && $r['redemption_rate'] < 50)
            ->sortBy('redemption_rate')
            ->take(5)
            ->values()
            ->all();

        $pdf = Pdf::loadView('reports.district-reach', [
            'meta' => $this->pdfMeta($request),
            'totals' => $totals,
            'headline' => $headline,
            'subhead' => $subhead,
            'leadingRows' => $leadingRows,
            'trailingRows' => $trailingRows,
        ]);

        return $pdf->stream($this->pdfFilename('district-reach'));
    }

    /**
     * Headline-only PDF for the Voucher Funnel report.
     */
    public function exportVoucherFunnelPdf(Request $request): Response
    {
        $payload = $this->voucherFunnel($request)->getData(true)['data'];
        $stages = $payload['stages'];
        $byType = $payload['by_package_type'];
        $selected = $payload['filters']['selected'];

        $seasonName = null;
        if ($selected['season_id']) {
            $season = Season::find($selected['season_id']);
            $seasonName = $season?->name;
        }

        $registered = collect($stages)->firstWhere('key', 'registered')['count'] ?? 0;
        $redeemed = collect($stages)->firstWhere('key', 'redeemed')['count'] ?? 0;
        $issued = collect($stages)->firstWhere('key', 'issued')['count'] ?? 0;

        $headline = $registered > 0
            ? sprintf(
                '%s farmers registered · %s vouchers issued · %s redeemed (%d%% conversion).',
                number_format($registered),
                number_format($issued),
                number_format($redeemed),
                $issued > 0 ? round(($redeemed / $issued) * 100) : 0,
            )
            : 'No farmers registered yet.';

        $subhead = $seasonName
            ? sprintf('Filtered to season %s.', $seasonName)
            : 'Showing all seasons combined.';

        $pdf = Pdf::loadView('reports.voucher-funnel', [
            'meta' => $this->pdfMeta($request),
            'stages' => $stages,
            'byType' => $byType,
            'headline' => $headline,
            'subhead' => $subhead,
            'filters' => [
                'season_name' => $seasonName,
                'package_type' => $selected['package_type'],
            ],
        ]);

        return $pdf->stream($this->pdfFilename('voucher-funnel'));
    }

    /**
     * Headline-only PDF for the Dealer Scorecard.
     */
    public function exportDealerScorecardPdf(Request $request): Response
    {
        $payload = $this->dealerScorecard()->getData(true)['data'];
        $rows = collect($payload['rows']);
        $totals = $payload['totals'];
        $top = $payload['top'];

        $activeDealers = $rows->filter(fn ($r) => $r['redemptions'] > 0)->count();
        $headline = $top && $top['redemptions'] > 0
            ? sprintf(
                '%s redemptions across %d active dealers — %s leads with %s.',
                number_format($totals['redemptions']),
                $activeDealers,
                $top['shop_name'],
                number_format($top['redemptions']),
            )
            : 'No redemptions logged yet.';

        $subhead = sprintf(
            '%d accredited dealers in total · %d active (have redeemed at least once).',
            $totals['dealers'],
            $activeDealers,
        );

        $topRows = $rows->filter(fn ($r) => $r['redemptions'] > 0)->take(8)->values()->all();
        $inactiveDealers = $rows
            ->filter(fn ($r) => $r['redemptions'] === 0 && $r['accreditation_status'] === 'ACCREDITED')
            ->take(8)
            ->values()
            ->all();

        $pdf = Pdf::loadView('reports.dealer-scorecard', [
            'meta' => $this->pdfMeta($request),
            'totals' => $totals,
            'activeDealers' => $activeDealers,
            'headline' => $headline,
            'subhead' => $subhead,
            'topRows' => $topRows,
            'inactiveDealers' => $inactiveDealers,
        ]);

        return $pdf->stream($this->pdfFilename('dealer-scorecard'));
    }

    /**
     * Headline-only PDF for the Validation Pipeline report.
     */
    public function exportValidationPipelinePdf(Request $request): Response
    {
        $payload = $this->validationPipeline()->getData(true)['data'];
        $rows = collect($payload['rows']);
        $totals = $payload['totals'];

        $headline = $totals['total'] > 0
            ? sprintf(
                '%s farmers validated of %s registered (%d%%) · %s still pending.',
                number_format($totals['validated']),
                number_format($totals['total']),
                round(($totals['validated'] / $totals['total']) * 100),
                number_format($totals['pending']),
            )
            : 'No farmers in the validation pipeline yet.';

        $subhead = $totals['rejected'] > 0
            ? sprintf('%s rejected and %s deregistered to date.', number_format($totals['rejected']), number_format($totals['deregistered']))
            : 'No rejections recorded.';

        $backlogRows = $rows->sortByDesc('pending')->take(8)->values()->all();

        $pdf = Pdf::loadView('reports.validation-pipeline', [
            'meta' => $this->pdfMeta($request),
            'totals' => $totals,
            'headline' => $headline,
            'subhead' => $subhead,
            'backlogRows' => $backlogRows,
        ]);

        return $pdf->stream($this->pdfFilename('validation-pipeline'));
    }

    /**
     * Validation pipeline per district: pending / validated / rejected / deregistered.
     */
    public function validationPipeline(): JsonResponse
    {
        $rows = Tenancy::table('farmers')
            ->join('groups', 'groups.id', '=', 'farmers.group_id')
            ->join('districts', 'districts.id', '=', 'groups.district_id')
            ->select('districts.name as district')
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'PENDING' THEN 1 END) as pending")
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'VALIDATED' THEN 1 END) as validated")
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'REJECTED' THEN 1 END) as rejected")
            ->selectRaw("COUNT(CASE WHEN farmers.validation_status = 'DEREGISTERED' THEN 1 END) as deregistered")
            ->groupBy('districts.name')
            ->orderBy('districts.name')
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
