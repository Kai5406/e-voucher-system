<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreRedemptionRequest;
use App\Http\Resources\HandOverResource;
use App\Http\Resources\RedemptionResource;
use App\Models\Redemption;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\RedemptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RedemptionController extends Controller
{
    public function __construct(
        private readonly RedemptionService $redemptions,
        private readonly CsvExporter $csv,
    ) {}

    /**
     * Build the shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = Redemption::query()->with([
            'voucher.farmer.group.district',
            'voucher.farmer.group.epa',
            'agroDealer.district',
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
        return RedemptionResource::make($redemption->load(['voucher.farmer', 'agroDealer', 'redeemedBy', 'collector']));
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
            'Confirmed by' => fn (Redemption $r) => $r->redeemedBy?->name,
            'Confirmed by (email)' => fn (Redemption $r) => $r->redeemedBy?->email,
            'Channel' => fn (Redemption $r) => $r->channel,
            'GPS lat' => fn (Redemption $r) => $r->gps_lat,
            'GPS lng' => fn (Redemption $r) => $r->gps_lng,
            'Notes' => fn (Redemption $r) => $r->notes,
        ], 'redemptions-'.now()->format('Y-m-d'));
    }
}
