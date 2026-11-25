<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VerificationMethod;
use App\Enums\VoucherCodeFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreGroupVoucherRequest;
use App\Http\Requests\Api\V1\StoreVoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Redemption;
use App\Models\RosterEntry;
use App\Models\Voucher;
use App\Models\VoucherPin;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\RedemptionService;
use App\Services\SettingsService;
use App\Services\VoucherLookupService;
use App\Services\VoucherNumberService;
use App\Services\VoucherPinService;
use App\Services\VoucherService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VoucherController extends Controller
{
    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly CsvExporter $csv,
        private readonly VoucherLookupService $lookup,
        private readonly SettingsService $settings,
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
        // One beneficiary's vouchers, for their own page.
        if ($farmerId = $request->query('farmer_id')) {
            $query->where('farmer_id', $farmerId);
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
        return VoucherResource::make($voucher->load([
            'farmer', 'package', 'group', 'season',
            'redemptions.collector', 'redemptions.agroDealer',
        ]));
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
        $code = VoucherLookupService::normalise($request->query('code'));
        abort_if($code === '', 422, 'A voucher code is required.');

        // Through the lookup service, not a direct where() on voucher_code.
        // A beneficiary may be holding a number the programme has since
        // renumbered — printed on a sheet, sent in an SMS, copied into a
        // notebook — and none of those copies changed when the database did.
        // Refusing them would turn a decision taken in an office into a person
        // sent home from a counter they travelled to reach.
        $voucher = $this->lookup->find($code, [
            'farmer.group.district',
            'farmer.group.epa',
            'farmer.village',
            'farmer.section',
            'package.items',
            'season',
            'redemptions.agroDealer.district',
            'redemptions.collector',
        ]);

        if ($voucher === null) {
            // A number two members share: the counter has to say who is here
            // before anything else, because each has their own package.
            $members = $this->lookup->members($code);

            if ($members->count() > 1) {
                return response()->json([
                    'message' => 'This voucher number is shared. Choose the member who is collecting.',
                    'voucher_number' => $code,
                    'members' => $members->map(fn ($v) => [
                        'voucher_code' => $v->voucher_code,
                        'full_name' => $v->farmer?->full_name,
                        'farmer_code' => $v->farmer?->farmer_code,
                        'status' => $v->status,
                    ])->values()->all(),
                ], 300);
            }
        }

        abort_if($voucher === null, 404, 'Voucher not found.');

        // Whether the dealer is holding an old number. Told rather than
        // silently corrected, so they can fix the beneficiary's paperwork
        // instead of leaving two numbers in circulation for ever.
        $searchedRetiredCode = $this->lookup->isRetired($code);

        $farmer = $voucher->farmer;
        $group = $farmer?->group;
        $package = $voucher->package;
        $season = $voucher->season;
        $redemptions = $voucher->redemptions;
        $latest = $redemptions->last();

        // Per item: the transaction that collected it, or nothing while it is
        // still outstanding. This is the list the dealer works from, so it is
        // computed here once rather than left for every client to derive.
        $collectedAt = $redemptions->keyBy('package_item_id');

        // The group's office bearers, for the "collected by a group leader"
        // path. Only validated ones: an unvalidated leader is refused at
        // redemption, so offering them here would only set up a refusal.
        $leaders = $group && $farmer
            ? $group->farmers()
                ->whereNotNull('office_role')
                ->where('validation_status', 'VALIDATED')
                ->where('id', '!=', $farmer->id)
                ->orderBy('office_role')
                ->get(['id', 'full_name', 'farmer_code', 'office_role', 'national_id'])
            : collect();

        $now = now();
        $expired = $voucher->expires_at !== null && $voucher->expires_at->isPast();

        $gates = [
            'farmer_validated' => $farmer?->validation_status === 'VALIDATED',
            'voucher_active' => $voucher->isOpen(),
            'season_active' => (bool) $season?->is_active,
            'not_expired' => ! $expired,
        ];

        // District match check: compare authed dealer's district to farmer's.
        $dealerMatch = null;
        if ($request->user()) {
            $dealer = $this->counterShop($request);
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
                // Set when the dealer typed a number this voucher used to carry.
                // The current code is above; this says what they searched with.
                'searched_code' => $code,
                'searched_code_retired' => $searchedRetiredCode,
                'status' => $voucher->status,
                'pin' => $this->pinState($voucher),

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
                    'allows_partial_redemption' => (bool) $package->allows_partial_redemption,
                    'items' => $package->items->map(function ($item) use ($collectedAt) {
                        $row = $collectedAt->get($item->id);

                        return [
                            'id' => $item->id,
                            'input_name' => $item->input_name,
                            'unit' => $item->unit,
                            'quantity' => $item->quantity,
                            'collected' => $row !== null,
                            'collected_at' => $row?->redeemed_at,
                            'collected_at_shop' => $row?->agroDealer?->shop_name,
                            'collected_by' => $row?->collected_by,
                            'collector' => $row?->collector ? [
                                'full_name' => $row->collector->full_name,
                                'office_role' => $row->collector->office_role,
                            ] : null,
                        ];
                    })->values()->all(),
                    'outstanding_count' => $package->items->reject(fn ($i) => $collectedAt->has($i->id))->count(),
                ] : null,
                'group_leaders' => $leaders->map(fn ($leader) => [
                    'id' => $leader->id,
                    'full_name' => $leader->full_name,
                    'farmer_code' => $leader->farmer_code,
                    'office_role' => $leader->office_role,
                    'national_id' => $leader->national_id,
                ])->values()->all(),
                'season' => $season ? [
                    'id' => $season->id,
                    'name' => $season->name,
                    'year' => $season->year,
                    'is_active' => (bool) $season->is_active,
                ] : null,
                // The most recent transaction keeps the original shape; the
                // full history — one entry per input — sits beside it.
                'redemption' => $latest ? $this->transaction($latest) : null,
                'redemptions' => $redemptions->map(fn (Redemption $row) => $this->transaction($row))->values()->all(),
                'dealer_match' => $dealerMatch,
                // What the counter has to prove before it can hand anything
                // over, and what this beneficiary can actually offer.
                //
                // Sent with the lookup rather than fetched separately so the
                // dealer learns "this person has no fingerprint on file"
                // while the farmer is still in front of them, instead of at
                // the moment they press Confirm.
                'verification' => $this->verificationBlock($farmer, $leaders),
                'gates' => $gates,
                'ready_to_redeem' => ! in_array(false, $gates, true),
            ],
        ]);
    }

    /**
     * What proof the counter must produce, and what this beneficiary can
     * offer.
     *
     * The second half is the useful part. A policy of "fingerprint only" is
     * no help to a dealer who cannot tell whether the person in front of them
     * has ever been enrolled, and finding out at Confirm-time means a queue
     * waiting while somebody telephones an officer. So the enrolled fingers
     * travel with the lookup — positions only, never a template. Nothing here
     * returns biometric data; that is `verify/identity` and its own
     * permission.
     *
     * @param  Collection<int, Farmer>  $leaders
     * @return array<string, mixed>
     */
    private function verificationBlock(?Farmer $farmer, Collection $leaders): array
    {
        $policy = $this->settings->verificationPolicy();

        $fingersFor = fn (?Farmer $person): array => $person === null
            ? []
            : $person->fingerprints()->orderBy('finger')->pluck('finger')->all();

        $farmerFingers = $fingersFor($farmer);

        // How good each stored print is, so the counter can ask for the best
        // finger first. Positions and numbers only, never templates.
        $qualityFor = fn (?Farmer $person): array => $person === null
            ? []
            : $person->fingerprints()->orderBy('finger')->get(['finger', 'quality'])
                ->mapWithKeys(fn ($print): array => [$print->finger->value => $print->quality])
                ->all();

        return [
            'policy' => $policy->value,
            'policy_label' => $policy->label(),
            'policy_description' => $policy->description(),
            'accepted_methods' => array_map(
                fn (VerificationMethod $m): array => [
                    'value' => $m->value,
                    'label' => $m->label(),
                    'description' => $m->description(),
                ],
                $policy->acceptedMethods(),
            ),
            // The beneficiary's own enrolment. Positions, not templates.
            'beneficiary_fingers' => $farmerFingers,
            'beneficiary_enrolled' => $farmerFingers !== [],
            // Each office bearer's too: when a leader collects, it is the
            // LEADER who has to be verified, so "can this leader be checked by
            // fingerprint" is a different question with a different answer.
            'leader_fingers' => $leaders
                ->mapWithKeys(fn ($leader): array => [$leader->id => $fingersFor($leader)])
                ->all(),
            'beneficiary_finger_quality' => (object) $qualityFor($farmer),
            'leader_finger_quality' => $leaders
                ->mapWithKeys(fn ($leader): array => [$leader->id => (object) $qualityFor($leader)])
                ->all(),
        ];
    }

    /**
     * One input handed over, as the lookup and the slip show it.
     *
     * @return array<string, mixed>
     */
    private function transaction(Redemption $row): array
    {
        return [
            'id' => $row->id,
            'package_item_id' => $row->package_item_id,
            'input_name' => $row->input_name,
            'unit' => $row->unit,
            'quantity' => $row->quantity,
            'redeemed_at' => $row->redeemed_at,
            'channel' => $row->channel,
            'completes_voucher' => (bool) $row->completes_voucher,
            'collected_by' => $row->collected_by,
            'collector' => $row->collector ? [
                'id' => $row->collector->id,
                'full_name' => $row->collector->full_name,
                'office_role' => $row->collector->office_role,
            ] : null,
            'dealer' => $row->agroDealer ? [
                'shop_name' => $row->agroDealer->shop_name,
                'shop_code' => $row->agroDealer->shop_code,
                'district' => $row->agroDealer->district?->name,
            ] : null,
        ];
    }

    /**
     * Dealer dashboard payload — today's count + recent redemptions + the
     * authed user's linked dealer profile. Used by the redemption portal's
     * idle screen.
     */
    public function dealerDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $dealer = $this->counterShop($request);
        // Someone allowed to work for any shop (the system admin) and not
        // linked to one picks the shop on the portal (PMU, November 2026).
        $picksShop = $user !== null
            && $user->can(RedemptionService::ANY_SHOP_PERMISSION)
            && ! AgroDealer::query()->where('user_id', $user->getKey())->exists();

        if ($dealer === null && $picksShop) {
            return response()->json([
                'data' => [
                    'dealer' => null,
                    'unlinked' => false,
                    'picks_shop' => true,
                    'today' => ['count' => 0, 'vouchers' => 0, 'by_package_type' => []],
                    'recent' => [],
                    'voucher_numbers' => $this->voucherNumbers(),
                    'rules' => $this->counterRules(),
                ],
            ]);
        }

        if ($dealer === null) {
            // Distinguish "no logged-in user" (impossible past the auth
            // middleware but defensive) from "user exists but no AgroDealer
            // row has user_id = this user" — the latter is the setup gap the
            // frontend renders a blocking explanatory state for.
            return response()->json([
                'data' => [
                    'dealer' => null,
                    'unlinked' => $user !== null,
                    'today' => ['count' => 0, 'vouchers' => 0, 'by_package_type' => []],
                    'recent' => [],
                    'voucher_numbers' => $this->voucherNumbers(),
                    'rules' => $this->counterRules(),
                ],
            ]);
        }

        // Every row is one input handed over, so "today" is counted twice:
        // transactions (what the ledger reconciles) and vouchers served.
        $startOfDay = now()->startOfDay();
        $today = Redemption::query()
            ->where('agro_dealer_id', $dealer->id)
            ->where('redeemed_at', '>=', $startOfDay);
        $countToday = (int) (clone $today)->count();
        $vouchersToday = (int) (clone $today)->distinct()->count('voucher_id');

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
                'input' => $r->label(),
                'completes_voucher' => (bool) $r->completes_voucher,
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
                'picks_shop' => $picksShop,
                'today' => [
                    'count' => $countToday,
                    'vouchers' => $vouchersToday,
                    'by_package_type' => $byType,
                ],
                'recent' => $recent,
                'voucher_numbers' => $this->voucherNumbers(),
                'rules' => $this->counterRules(),
            ],
        ]);
    }

    /**
     * What this office's voucher numbers look like, so the counter can show
     * a real example and knows when one number belongs to two members.
     * Each office keeps its own format (IFAD uses PMU's serials, ILSA its
     * own sequential codes), so the example comes from this office's data.
     *
     * @return array{format: string, example: string, shared: bool}
     */
    private function voucherNumbers(): array
    {
        $format = $this->settings->voucherCodeFormat();

        $example = match ($format) {
            VoucherCodeFormat::RANDOM => Voucher::query()->latest()->value('voucher_code') ?? 'V-7KQ2M9XA',
            VoucherCodeFormat::PROVIDED => RosterEntry::query()->whereNotNull('voucher_number')->value('voucher_number')
                ?? RosterEntry::query()->whereNotNull('source_serial')->orderBy('source_row')->value('source_serial')
                ?? 'BLK001-0001',
            VoucherCodeFormat::SEQUENTIAL => RosterEntry::query()->whereNotNull('voucher_code')->orderBy('voucher_code')->value('voucher_code')
                ?? $this->firstSequentialCode()
                ?? 'MZS014-0001',
        };

        return [
            'format' => $format->value,
            'example' => (string) $example,
            'shared' => $format === VoucherCodeFormat::PROVIDED,
        ];
    }

    /**
     * Whether the counter should ask for the member's SMS PIN. Never the PIN
     * itself, which only its hash is kept of anyway.
     *
     * @return array{required: bool, issued: bool, locked: bool}
     */
    private function pinState(Voucher $voucher): array
    {
        $record = VoucherPin::query()->where('voucher_id', $voucher->getKey())->first();

        return [
            'required' => $this->settings->pinRequired(),
            'issued' => $record !== null,
            'locked' => $record?->isLocked() ?? false,
        ];
    }

    /**
     * The office's counter rules, for the dealer app to follow. The server
     * enforces every one of them; the app only shows them in time.
     *
     * @return array{verification_policy: string, pin_required: bool, pairs_together: bool, shared_numbers: bool}
     */
    private function counterRules(): array
    {
        return [
            'verification_policy' => $this->settings->verificationPolicy()->value,
            'pin_required' => $this->settings->pinRequired(),
            'pairs_together' => $this->settings->pairsTogether(),
            'shared_numbers' => $this->settings->voucherCodeFormat() === VoucherCodeFormat::PROVIDED,
        ];
    }

    /** The first number the office's first FO would get, before any are made. */
    private function firstSequentialCode(): ?string
    {
        $foCode = RosterEntry::query()->whereNotNull('source_fo_code')->orderBy('source_fo_code')->value('source_fo_code');

        return $foCode === null ? null : app(VoucherNumberService::class)->buildSequentialCode($foCode, 1);
    }

    /**
     * The shop at this counter: the user's own linked shop, or, for someone
     * allowed to work for any shop, the one they picked (`agro_dealer_id`).
     */
    /**
     * Every hand-over at this counter's shop, newest first, a page at a
     * time: the phone's transaction list. A dealer sees their own shop only;
     * an admin the shop they picked. Search by member name or voucher code.
     */
    public function dealerRedemptions(Request $request): JsonResponse
    {
        $dealer = $this->counterShop($request);
        $perPage = max(1, min(50, (int) $request->query('per_page', 20)));

        if ($dealer === null) {
            return response()->json([
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
            ]);
        }

        $search = trim((string) $request->query('search', ''));
        $farmerId = $request->query('farmer_id');

        $page = Redemption::query()
            ->where('agro_dealer_id', $dealer->id)
            ->with(['voucher.farmer', 'redeemedBy:id,name'])
            ->when(is_string($farmerId) && $farmerId !== '', fn ($query) => $query
                ->whereHas('voucher', fn ($voucher) => $voucher->where('farmer_id', $farmerId)))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.mb_strtolower($search).'%';
                $query->whereHas('voucher', fn ($voucher) => $voucher
                    ->whereRaw('lower(voucher_code) like ?', [$like])
                    ->orWhereHas('farmer', fn ($farmer) => $farmer->whereRaw('lower(full_name) like ?', [$like])));
            })
            ->orderByDesc('redeemed_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Redemption $r) => [
                'id' => $r->id,
                'redeemed_at' => $r->redeemed_at?->toIso8601String(),
                'voucher_code' => $r->voucher?->voucher_code,
                'farmer_name' => $r->voucher?->farmer?->full_name,
                'input' => $r->label(),
                'completes_voucher' => (bool) $r->completes_voucher,
                'verification_method' => $r->verification_method,
                'served_by' => $r->redeemedBy?->name,
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * The people this counter's shop has served, one row each, most recent
     * first, a page at a time: the phone's transaction list. Their own
     * hand-overs come from dealerRedemptions with farmer_id.
     */
    public function dealerBeneficiaries(Request $request): JsonResponse
    {
        $dealer = $this->counterShop($request);
        $perPage = max(1, min(50, (int) $request->query('per_page', 20)));
        $empty = ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0];

        if ($dealer === null) {
            return response()->json(['data' => [], 'meta' => $empty]);
        }

        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $page = Redemption::query()
            ->join('vouchers', 'vouchers.id', '=', 'redemptions.voucher_id')
            ->join('farmers', 'farmers.id', '=', 'vouchers.farmer_id')
            ->where('redemptions.agro_dealer_id', $dealer->id)
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->whereRaw('lower(farmers.full_name) like ?', ['%'.$search.'%'])
                ->orWhereRaw('lower(vouchers.voucher_code) like ?', ['%'.$search.'%'])))
            ->groupBy('vouchers.farmer_id')
            ->selectRaw('vouchers.farmer_id, count(*) as hand_overs, max(redemptions.redeemed_at) as last_redeemed_at')
            ->orderByDesc('last_redeemed_at')
            ->orderBy('vouchers.farmer_id')
            ->paginate($perPage);

        $farmers = Farmer::query()
            ->whereIn('id', $page->getCollection()->pluck('farmer_id'))
            ->with(['vouchers:id,farmer_id,voucher_code,status', 'group:id,name'])
            ->get()
            ->keyBy('id');

        return response()->json([
            'data' => $page->getCollection()->map(function ($row) use ($farmers) {
                $farmer = $farmers->get($row->farmer_id);

                return [
                    'farmer_id' => $row->farmer_id,
                    'full_name' => $farmer?->full_name,
                    'farmer_code' => $farmer?->farmer_code,
                    'group' => $farmer?->group?->name,
                    'voucher_codes' => $farmer?->vouchers->pluck('voucher_code')->values() ?? [],
                    'hand_overs' => (int) $row->hand_overs,
                    'last_redeemed_at' => $row->last_redeemed_at === null
                        ? null
                        : Carbon::parse($row->last_redeemed_at)->toIso8601String(),
                    'has_photo' => (bool) $farmer?->photo_path,
                ];
            })->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * A served beneficiary's photo, to the counter that served them. Anyone
     * else gets the 404 a stranger would.
     */
    public function dealerBeneficiaryPhoto(Request $request, Farmer $farmer): Response
    {
        $dealer = $this->counterShop($request);
        $served = $dealer !== null && Redemption::query()
            ->where('agro_dealer_id', $dealer->id)
            ->whereHas('voucher', fn ($voucher) => $voucher->where('farmer_id', $farmer->getKey()))
            ->exists();

        abort_unless($served, 404);

        return app(FarmerPhotoController::class)->show($farmer);
    }

    private function counterShop(Request $request): ?AgroDealer
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        $own = AgroDealer::query()->with('district')->where('user_id', $user->getKey())->first();
        if ($own !== null) {
            return $own;
        }

        $picked = $request->query('agro_dealer_id');
        if (is_string($picked) && $picked !== '' && $user->can(RedemptionService::ANY_SHOP_PERMISSION)) {
            return AgroDealer::query()->with('district')->find($picked);
        }

        return null;
    }

    public function cancel(Voucher $voucher): VoucherResource
    {
        return VoucherResource::make(
            $this->vouchers->cancel($voucher)->load(['farmer', 'package', 'group', 'season'])
        );
    }

    /**
     * Send the member a new PIN. The old one stops working at once, and the
     * new one goes only to the phone on file.
     */
    public function resetPin(Request $request, Voucher $voucher): JsonResponse
    {
        if (! $voucher->isOpen()) {
            return response()->json(['message' => 'This voucher is no longer open, so it needs no PIN.'], 422);
        }

        $pin = app(VoucherPinService::class)->issue($voucher, $request->user(), 'reset');

        return response()->json([
            'message' => 'A new PIN is on its way to the phone on file. The old PIN no longer works.',
            'data' => ['issued_at' => $pin->issued_at?->toIso8601String()],
        ]);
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
