<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VerificationMethod;
use App\Enums\VerificationPolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SetVerificationPolicyRequest;
use App\Http\Requests\Api\V1\StoreRedemptionRequest;
use App\Http\Resources\HandOverResource;
use App\Http\Resources\RedemptionResource;
use App\Models\Redemption;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\PairPassService;
use App\Services\RedemptionService;
use App\Services\RedemptionVerificationService;
use App\Services\SettingsService;
use App\Services\VoucherLookupService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RedemptionController extends Controller
{
    public function __construct(
        private readonly RedemptionService $redemptions,
        private readonly CsvExporter $csv,
        private readonly SettingsService $settings,
        private readonly RedemptionVerificationService $verification,
    ) {}

    /**
     * What proof the counter must have today, and whether the programme could
     * actually demand more.
     *
     * The coverage figure is the point of this endpoint. Switching to
     * fingerprint-only looks like a straight improvement until you notice how
     * many validated beneficiaries have no finger on file: every one of them
     * moves onto the override path, which is one dealer's word instead of a
     * document. So the number sits next to the switch, and the console shows
     * it before the choice rather than after.
     */
    public function verificationPolicy(): JsonResponse
    {
        $policy = $this->settings->verificationPolicy();
        $coverage = $this->verification->biometricCoverage();

        return response()->json([
            'data' => [
                'policy' => $policy->value,
                'policy_label' => $policy->label(),
                'policy_description' => $policy->description(),
                'accepted_methods' => array_map(
                    fn (VerificationMethod $m): string => $m->value,
                    $policy->acceptedMethods(),
                ),
                'options' => array_map(fn (VerificationPolicy $p): array => [
                    'value' => $p->value,
                    'label' => $p->label(),
                    'description' => $p->description(),
                ], VerificationPolicy::cases()),
                'biometric_coverage' => $coverage,
                // Said out loud rather than left for a reader to work out.
                // Tightening the policy while this is true is a decision to
                // push people onto overrides, and it should be taken knowingly.
                'tightening_would_exclude' => $coverage['uncovered'],
                // Whether a hand-over must quote the member's PIN.
                'pin_required' => $this->settings->pinRequired(),
                // Whether both members of a shared number must be checked
                // together before either is served.
                'pairs_together' => $this->settings->pairsTogether(),
            ],
            'meta' => [
                // There is no setting that accepts a voucher number on its
                // own, and the console says so where somebody might look for
                // one.
                'no_off_switch' => true,
                'overrides' => [
                    'permission' => 'redemptions.override_verification',
                    'requires_reason' => true,
                ],
            ],
        ]);
    }

    /**
     * Change the policy.
     *
     * Takes effect on the next hand-over and rewrites nothing: every
     * redemption keeps a copy of the policy that was in force on its day, so
     * tightening this does not turn yesterday's card checks into violations.
     */
    public function setVerificationPolicy(SetVerificationPolicyRequest $request): JsonResponse
    {
        $this->settings->setVerificationPolicy(
            $request->policy(),
            $request->user(),
            (string) $request->validated('note'),
        );

        return $this->verificationPolicy();
    }

    /**
     * Turn the PIN requirement on or off at the counter. Leave it off until
     * SMS is live: with the log driver nobody has received a PIN.
     */
    /**
     * Turn "shared numbers are served together" on or off for this office.
     */
    public function setPairsTogether(Request $request): JsonResponse
    {
        $data = $request->validate([
            'together' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->settings->setPairsTogether((bool) $data['together'], $request->user(), $data['note'] ?? null);
        $this->settings->flush();

        return $this->verificationPolicy();
    }

    /**
     * Check both members of a shared voucher number together, and return the
     * pass each of their hand-overs then quotes.
     */
    public function pairCheck(Request $request): JsonResponse
    {
        $data = $request->validate([
            'voucher_number' => ['required', 'string', 'max:40'],
            'members' => ['required', 'array', 'min:2', 'max:10'],
            'members.*.voucher_id' => ['required', 'uuid'],
            'members.*.verification_method' => ['required', Rule::enum(VerificationMethod::class)],
            'members.*.verification_ticket_id' => ['nullable', 'uuid'],
            'members.*.verification_score' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'members.*.verification_finger' => ['nullable', 'string', 'max:20'],
            'members.*.verification_note' => ['nullable', 'string', 'max:500'],
            'members.*.pin' => ['nullable', 'string', 'regex:/^\d{6}$/'],
        ]);

        $pass = app(PairPassService::class)->issue(
            VoucherLookupService::normalise($data['voucher_number']),
            $data['members'],
            $request->user(),
        );

        return response()->json(['data' => [
            'pair_pass_id' => $pass->id,
            'voucher_ids' => $pass->voucher_ids,
            'expires_at' => $pass->expires_at->toIso8601String(),
        ]], 201);
    }

    public function setPinRequired(Request $request): JsonResponse
    {
        $data = $request->validate([
            'required' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->settings->setPinRequired((bool) $data['required'], $request->user(), $data['note'] ?? null);
        $this->settings->flush();

        return $this->verificationPolicy();
    }

    /**
     * Build the shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = Redemption::query()->with([
            'voucher.farmer.group.district',
            'voucher.farmer.group.epa',
            'agroDealer.district',
            'supplier',
            'redeemedBy',
            'collector',
        ]);

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->whereHas('voucher', fn ($v) => $v->where('voucher_code', $op, $like))
                    ->orWhereHas('agroDealer', fn ($d) => $d
                        ->where('shop_name', $op, $like)
                        ->orWhere('shop_code', $op, $like));
            });
        }

        if ($channel = $request->query('channel')) {
            $query->where('channel', $channel);
        }
        if ($dealerId = $request->query('agro_dealer_id')) {
            $query->where('agro_dealer_id', $dealerId);
        }
        // Place filters follow the member, not the shop: a redemption counts
        // where the member's group (the FO) sits.
        foreach (['district_id', 'epa_id'] as $place) {
            if ($value = $request->query($place)) {
                $query->whereHas('voucher.farmer.group', fn ($g) => $g->where($place, $value));
            }
        }
        if ($groupId = $request->query('group_id')) {
            $query->whereHas('voucher.farmer', fn ($f) => $f->where('group_id', $groupId));
        }

        $sort = $request->query('sort', '-redeemed_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['redeemed_at', 'channel', 'created_at'];
        if (in_array($column, $allowedSorts, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->latest('redeemed_at');
        }

        return $query;
    }

    /**
     * Paginated, filterable index. `?all=1` returns every row (exports).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->filteredQuery($request);

        if ($request->boolean('all')) {
            return RedemptionResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return RedemptionResource::collection($query->paginate($perPage));
    }

    /**
     * Hand over one or more inputs. Writes one redemption per input and
     * answers with all of them, plus the voucher and what is still owed.
     */
    public function store(StoreRedemptionRequest $request): JsonResponse
    {
        $handOver = $this->redemptions->redeem($request->validated(), $request->user());

        // A replayed `client_reference` returns the original rows: 200, not
        // 201, so a retrying dealer app can tell "already done" from "done".
        return HandOverResource::make($handOver)
            ->response()
            ->setStatusCode($handOver->replayed ? 200 : 201);
    }

    public function show(Redemption $redemption): RedemptionResource
    {
        return RedemptionResource::make($redemption->load(['voucher.farmer', 'agroDealer', 'supplier', 'redeemedBy', 'collector']));
    }

    /**
     * Stream the filtered redemption set as CSV — mirrors what's on screen.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.redemptions', null, ['filters' => $request->query()]);

        return $this->csv->stream($this->filteredQuery($request), [
            'Redeemed at' => fn (Redemption $r) => $r->redeemed_at,
            'Voucher code' => fn (Redemption $r) => $r->voucher?->voucher_code,
            'Package type' => fn (Redemption $r) => $r->voucher?->package_type,
            'Farmer' => fn (Redemption $r) => $r->voucher?->farmer?->full_name,
            'Farmer code' => fn (Redemption $r) => $r->voucher?->farmer?->farmer_code,
            'District' => fn (Redemption $r) => $r->voucher?->farmer?->group?->district?->name,
            'Agro-dealer' => fn (Redemption $r) => $r->supplier?->name,
            'Dealer shop' => fn (Redemption $r) => $r->agroDealer?->shop_name,
            'Dealer code' => fn (Redemption $r) => $r->agroDealer?->shop_code,
            'Dealer district' => fn (Redemption $r) => $r->agroDealer?->district?->name,
            'Input' => fn (Redemption $r) => $r->input_name,
            'Unit' => fn (Redemption $r) => $r->unit,
            'Quantity' => fn (Redemption $r) => $r->quantity,
            'Completes voucher' => fn (Redemption $r) => $r->completes_voucher ? 'yes' : 'no',
            'Collected by' => fn (Redemption $r) => $r->collected_by === Redemption::COLLECTED_BY_GROUP_LEADER
                ? trim(($r->collector?->full_name ?? 'group leader').' ('.strtolower((string) $r->collector?->office_role).')')
                : 'farmer',
            // How the person collecting was proved. Three columns rather than
            // one, because the question M&E actually asks of this export is
            // "which hand-overs went out with no second factor, and what
            // reason was given" - and that has to be filterable in a
            // spreadsheet, not buried in a sentence.
            'Verified by' => fn (Redemption $r) => $r->verificationSummary(),
            'Override' => fn (Redemption $r) => $r->verification_overridden ? 'YES' : 'no',
            'Verification note' => fn (Redemption $r) => $r->verification_note,
            'Confirmed by' => fn (Redemption $r) => $r->redeemedBy?->name,
            'Confirmed by (email)' => fn (Redemption $r) => $r->redeemedBy?->email,
            'Channel' => fn (Redemption $r) => $r->channel,
            'GPS lat' => fn (Redemption $r) => $r->gps_lat,
            'GPS lng' => fn (Redemption $r) => $r->gps_lng,
            'Notes' => fn (Redemption $r) => $r->notes,
        ], 'redemptions-'.now()->format('Y-m-d'));
    }
}
