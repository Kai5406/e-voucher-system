<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreGroupVoucherRequest;
use App\Http\Requests\Api\V1\StoreVoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\AgroDealer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Redemption;
use App\Models\Voucher;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\VoucherService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VoucherController extends Controller
{
    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly CsvExporter $csv,
    ) {}

    /**
     * Build the shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = Voucher::query()->with(['farmer.group', 'package', 'group', 'season']);

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('voucher_code', $op, $like)
                    ->orWhereHas('farmer', fn ($f) => $f
                        ->where('full_name', $op, $like)
                        ->orWhere('farmer_code', $op, $like))
                    ->orWhereHas('package', fn ($p) => $p->where('name', $op, $like))
                    ->orWhereHas('group', fn ($g) => $g->where('name', $op, $like));
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('package_type')) {
            $query->where('package_type', $type);
        }
        if ($seasonId = $request->query('season_id')) {
            $query->where('season_id', $seasonId);
        }

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['created_at', 'voucher_code', 'status', 'package_type', 'issued_at'];
        if (in_array($column, $allowedSorts, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->latest();
        }

        return $query;
    }

    /**
     * Paginated, filterable index. `?all=1` returns every row (selects/exports).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->filteredQuery($request);

        if ($request->boolean('all')) {
            return VoucherResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return VoucherResource::collection($query->paginate($perPage));
    }

    /**
     * Issue one package to every eligible member of a group.
     *
     * Answers 200 with a report, not 201 with a resource: the run is expected to
     * be partial. `skipped` names each farmer it passed over and why, so the
     * officer can fix those records and run it again — which is safe, because
     * the eligibility rule makes a second run skip everyone already served.
     */
    public function bulkStore(StoreGroupVoucherRequest $request): JsonResponse
    {
        /** @var Group $group */
        $group = Group::query()->findOrFail($request->validated('group_id'));
        /** @var Package $package */
        $package = Package::query()->findOrFail($request->validated('package_id'));

        $report = $this->vouchers->allocateToGroup($group, $package, $request->user());

        return response()->json([
            'data' => [
                'group' => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'group_code' => $group->group_code,
                ],
                'package' => [
                    'id' => $package->id,
                    'name' => $package->name,
                    'type' => $package->type,
                ],
                'members' => $report['members'],
                'issued' => count($report['allocated']),
                'skipped' => count($report['skipped']),
                'vouchers' => VoucherResource::collection(
                    collect($report['allocated'])->map(
                        fn (Voucher $voucher) => $voucher->load(['farmer', 'package.items', 'group', 'season'])
                    )
                ),
                'skipped_details' => $report['skipped'],
            ],
        ]);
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
                'farmer.group.district',
                'farmer.group.epa',
                'farmer.village',
                'farmer.section',
                'package.items',
                'season',
                'redemption.agroDealer.district',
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
                ->with('district')
                ->where('user_id', $request->user()->getKey())
                ->first();
            if ($dealer && $group) {
                $dealerDistrict = $dealer->district?->name;
                $farmerDistrict = $group->district?->name;
                $dealerMatch = [
                    'dealer_district' => $dealerDistrict,
                    'farmer_district' => $farmerDistrict,
                    'matches' => $dealerDistrict && $farmerDistrict
                        && strcasecmp($dealerDistrict, $farmerDistrict) === 0,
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
                        'district' => $group->district?->name,
                        'district_code' => $group->district?->code,
                        'vote_code' => $group->district?->vote_code,
                        'epa' => $group->epa?->name,
                    ] : null,
                    // Farmer-level location chain — wins over group-level
                    // for slip display because individual farmers may live
                    // in different villages within the same group's EPA.
                    'village' => $farmer->village?->name,
                    'section' => $farmer->section?->name,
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
                        'district' => $redemption->agroDealer->district?->name,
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
            ? AgroDealer::query()->with('district')->where('user_id', $user->getKey())->first()
            : null;

        if ($dealer === null) {
            // Distinguish "no logged-in user" (impossible past the auth
            // middleware but defensive) from "user exists but no AgroDealer
            // row has user_id = this user" — the latter is the setup gap the
            // frontend renders a blocking explanatory state for.
            return response()->json([
                'data' => [
                    'dealer' => null,
                    'unlinked' => $user !== null,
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
                    'district' => $dealer->district?->name,
                    'accreditation_status' => $dealer->accreditation_status,
                ],
                'unlinked' => false,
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

    /**
     * Stream the filtered voucher set as CSV — mirrors what's on screen.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.vouchers', null, ['filters' => $request->query()]);

        return $this->csv->stream($this->filteredQuery($request), [
            'Voucher code' => fn (Voucher $v) => $v->voucher_code,
            'Status' => fn (Voucher $v) => $v->status,
            'Package' => fn (Voucher $v) => $v->package?->name,
            'Package type' => fn (Voucher $v) => $v->package_type,
            'Season' => fn (Voucher $v) => $v->season?->name,
            'Farmer code' => fn (Voucher $v) => $v->farmer?->farmer_code,
            'Farmer name' => fn (Voucher $v) => $v->farmer?->full_name,
            'Group' => fn (Voucher $v) => $v->group?->name,
            'District' => fn (Voucher $v) => $v->farmer?->group?->district,
            'Issued at' => fn (Voucher $v) => $v->issued_at,
            'Redeemed at' => fn (Voucher $v) => $v->redeemed_at,
            'Expires at' => fn (Voucher $v) => $v->expires_at,
        ], 'vouchers-'.now()->format('Y-m-d'));
    }
}
