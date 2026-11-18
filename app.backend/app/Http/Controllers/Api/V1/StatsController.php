<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Voucher;
use App\Services\AllocationStatusService;
use App\Services\VerificationProgressService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;

class StatsController extends Controller
{
    public function __construct(private readonly AllocationStatusService $allocationStatus) {}

    /**
     * Programme-wide live counts for the dashboard.
     */
    public function index(): JsonResponse
    {
        $issued = (int) Voucher::query()->whereIn('status', ['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED'])->count();
        $redeemed = (int) Voucher::query()->where('status', 'REDEEMED')->count();
        $partial = (int) Voucher::query()->where('status', 'PARTIALLY_REDEEMED')->count();

        return response()->json([
            'data' => [
                'registered_farmers' => (int) Farmer::query()->count(),
                'total_groups' => (int) Group::query()->count(),
                'vouchers_issued' => $issued,
                'vouchers_redeemed' => $redeemed,
                'vouchers_partially_redeemed' => $partial,
                'redemption_rate' => $issued === 0 ? 0 : (int) round(($redeemed / $issued) * 100),
            ],
        ]);
    }

    /**
     * The verification exercise, district by district.
     */
    public function verification(VerificationProgressService $progress): JsonResponse
    {
        return response()->json(['data' => $progress->summary()]);
    }

    /**
     * Breakdowns powering the dashboard charts.
     */
    public function breakdowns(): JsonResponse
    {
        $voucherStatus = Voucher::query()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();

        $voucherTypes = Voucher::query()
            ->whereIn('status', ['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED'])
            ->selectRaw('package_type, COUNT(*) as count')
            ->groupBy('package_type')
            ->pluck('count', 'package_type')
            ->map(fn ($v) => (int) $v)
            ->all();

        // Districts moved to a reference table in Phase 2 — join through it
        // so the chart label stays the district name. Groups without a
        // resolved district (legacy NULL backfill) fall under "Unknown".
        $groupsByDistrict = Tenancy::table('groups')
            ->leftJoin('districts', 'districts.id', '=', 'groups.district_id')
            ->selectRaw('COALESCE(districts.name, ?) as district, COUNT(*) as count', ['Unknown'])
            ->groupBy('district')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['district' => (string) $row->district, 'count' => (int) $row->count])
            ->values()
            ->all();

        $validationStatus = Farmer::query()
            ->selectRaw('validation_status, COUNT(*) as count')
            ->groupBy('validation_status')
            ->pluck('count', 'validation_status')
            ->map(fn ($v) => (int) $v)
            ->all();

        $validated = Farmer::query()->where('validation_status', 'VALIDATED')->get();
        $statuses = $this->allocationStatus->statusesFor($validated);
        $allocationStatus = ['FULL' => 0, 'PARTIAL' => 0, 'NONE' => 0];
        foreach ($statuses as $status) {
            if (isset($allocationStatus[$status])) {
                $allocationStatus[$status]++;
            }
        }

        return response()->json([
            'data' => [
                'voucher_status' => $voucherStatus,
                'voucher_types' => $voucherTypes,
                'groups_by_district' => $groupsByDistrict,
                'validation_status' => $validationStatus,
                'allocation_status' => $allocationStatus,
            ],
        ]);
    }
}
