<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreVoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\AgroDealer;
use App\Models\Redemption;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VoucherController extends Controller
{
    public function __construct(private readonly VoucherService $vouchers) {}

    public function index(): AnonymousResourceCollection
    {
        return VoucherResource::collection(
            Voucher::query()->with(['farmer', 'package', 'group', 'season'])->latest()->get()
        );
    }

    public function store(StoreVoucherRequest $request): JsonResponse
    {
        $voucher = $this->vouchers->allocate($request->validated(), $request->user());

        return VoucherResource::make($voucher->load(['farmer', 'package', 'group', 'season']))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Voucher $voucher): VoucherResource
    {
        return VoucherResource::make($voucher->load(['farmer', 'package', 'group', 'season']));
    }

    /**
     * Dealer-facing lookup: find a voucher by its code and return a rich
     * payload tailored to the redemption screen — package items the dealer
     * must hand over, the four readiness gates (farmer validated, voucher
     * active, season active, not expired), the dealer's own district vs the
     * farmer's for a fraud signal, and the prior redemption (if any) so we
     * can show "already redeemed by …".
     *
     * Top-level `voucher_code` and `status` are preserved for back-compat
     * with the original lookup contract.
     */
    public function lookup(Request $request): JsonResponse
    {
        $code = strtoupper(trim((string) $request->query('code', '')));
        abort_if($code === '', 422, 'A voucher code is required.');

        $voucher = Voucher::query()
            ->with([
                'farmer.group',
                'package.items',
                'season',
                'redemption.agroDealer',
            ])
            ->where('voucher_code', $code)
            ->first();

        abort_if($voucher === null, 404, 'Voucher not found.');

        $farmer = $voucher->farmer;
        $group = $farmer?->group;
        $package = $voucher->package;
        $season = $voucher->season;
        $redemption = $voucher->redemption;

        $now = now();
        $expired = $voucher->expires_at !== null && $voucher->expires_at->isPast();

        $gates = [
            'farmer_validated' => $farmer?->validation_status === 'VALIDATED',
            'voucher_active' => $voucher->status === 'ISSUED',
            'season_active' => (bool) $season?->is_active,
            'not_expired' => ! $expired,
        ];

        // District match check: compare authed dealer's district to farmer's.
        $dealerMatch = null;
        if ($request->user()) {
            $dealer = AgroDealer::query()
                ->where('user_id', $request->user()->getKey())
                ->first();
            if ($dealer && $group) {
                $dealerMatch = [
                    'dealer_district' => $dealer->district,
                    'farmer_district' => $group->district,
                    'matches' => strcasecmp((string) $dealer->district, (string) $group->district) === 0,
                ];
            }
        }

        return response()->json([
            'data' => [
                // back-compat top-level fields
                'voucher_code' => $voucher->voucher_code,
                'status' => $voucher->status,

                'voucher' => [
                    'id' => $voucher->id,
                    'code' => $voucher->voucher_code,
                    'status' => $voucher->status,
                    'package_type' => $voucher->package_type,
                    'issued_at' => $voucher->issued_at,
                    'redeemed_at' => $voucher->redeemed_at,
                    'expires_at' => $voucher->expires_at,
                ],
                'farmer' => $farmer ? [
                    'id' => $farmer->id,
                    'full_name' => $farmer->full_name,
                    'farmer_code' => $farmer->farmer_code,
                    'phone' => $farmer->phone,
                    'gender' => $farmer->gender,
                    'age' => $farmer->age,
                    'household_size' => $farmer->household_size,
                    'validation_status' => $farmer->validation_status,
                    'group' => $group ? [
                        'id' => $group->id,
                        'name' => $group->name,
                        'group_code' => $group->group_code,
                        'district' => $group->district,
                        'epa' => $group->epa,
                    ] : null,
                ] : null,
                'package' => $package ? [
                    'id' => $package->id,
                    'name' => $package->name,
                    'type' => $package->type,
                    'items' => $package->items->map(fn ($item) => [
                        'input_name' => $item->input_name,
                        'unit' => $item->unit,
                        'quantity' => $item->quantity,
                    ])->values()->all(),
                ] : null,
                'season' => $season ? [
                    'id' => $season->id,
                    'name' => $season->name,
                    'year' => $season->year,
                    'is_active' => (bool) $season->is_active,
                ] : null,
                'redemption' => $redemption ? [
                    'redeemed_at' => $redemption->redeemed_at,
                    'channel' => $redemption->channel,
                    'dealer' => $redemption->agroDealer ? [
                        'shop_name' => $redemption->agroDealer->shop_name,
                        'shop_code' => $redemption->agroDealer->shop_code,
                        'district' => $redemption->agroDealer->district,
                    ] : null,
                ] : null,
                'dealer_match' => $dealerMatch,
                'gates' => $gates,
                'ready_to_redeem' => ! in_array(false, $gates, true),
            ],
        ]);
    }

    /**
     * Dealer dashboard payload — today's count + recent redemptions + the
     * authed user's linked dealer profile. Used by the redemption portal's
     * idle screen.
     */
    public function dealerDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $dealer = $user
            ? AgroDealer::query()->where('user_id', $user->getKey())->first()
            : null;

        if ($dealer === null) {
            return response()->json([
                'data' => [
                    'dealer' => null,
                    'today' => ['count' => 0, 'by_package_type' => []],
                    'recent' => [],
                ],
            ]);
        }

        $startOfDay = now()->startOfDay();
        $countToday = (int) Redemption::query()
            ->where('agro_dealer_id', $dealer->id)
            ->where('redeemed_at', '>=', $startOfDay)
            ->count();

        $byType = Redemption::query()
            ->where('redemptions.agro_dealer_id', $dealer->id)
            ->where('redemptions.redeemed_at', '>=', $startOfDay)
            ->join('vouchers', 'vouchers.id', '=', 'redemptions.voucher_id')
            ->selectRaw('vouchers.package_type, COUNT(*) as c')
            ->groupBy('vouchers.package_type')
            ->pluck('c', 'package_type')
            ->map(fn ($v) => (int) $v)
            ->all();

        $recent = Redemption::query()
            ->where('agro_dealer_id', $dealer->id)
            ->with(['voucher.farmer'])
            ->orderByDesc('redeemed_at')
            ->limit(6)
            ->get()
            ->map(fn (Redemption $r) => [
                'id' => $r->id,
                'redeemed_at' => $r->redeemed_at?->toIso8601String(),
                'voucher_code' => $r->voucher?->voucher_code,
                'package_type' => $r->voucher?->package_type,
                'farmer_name' => $r->voucher?->farmer?->full_name,
            ])
            ->values();

        return response()->json([
            'data' => [
                'dealer' => [
                    'id' => $dealer->id,
                    'shop_name' => $dealer->shop_name,
                    'shop_code' => $dealer->shop_code,
                    'district' => $dealer->district,
                    'accreditation_status' => $dealer->accreditation_status,
                ],
                'today' => [
                    'count' => $countToday,
                    'by_package_type' => $byType,
                ],
                'recent' => $recent,
            ],
        ]);
    }

    public function cancel(Voucher $voucher): VoucherResource
    {
        return VoucherResource::make(
            $this->vouchers->cancel($voucher)->load(['farmer', 'package', 'group', 'season'])
        );
    }

    public function destroy(Voucher $voucher): JsonResponse
    {
        $this->vouchers->delete($voucher);

        return response()->json(null, 204);
    }
}
