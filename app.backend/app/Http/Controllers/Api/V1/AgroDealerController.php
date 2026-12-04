<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAgroDealerRequest;
use App\Http\Requests\Api\V1\UpdateAgroDealerRequest;
use App\Http\Resources\AgroDealerResource;
use App\Models\AgroDealer;
use App\Services\AgroDealerService;
use App\Services\Auditor;
use App\Services\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgroDealerController extends Controller
{
    public function __construct(
        private readonly AgroDealerService $dealers,
        private readonly CsvExporter $csv,
    ) {}

    /**
     * Build the shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = AgroDealer::query()
            ->with(['user', 'district.region', 'epa', 'suppliers']);

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('shop_name', $op, $like)
                    ->orWhere('shop_code', $op, $like)
                    ->orWhere('owner_name', $op, $like)
                    ->orWhereHas('district', fn ($d) => $d->where('name', $op, $like))
                    ->orWhereHas('epa', fn ($e) => $e->where('name', $op, $like));
            });
        }

        if ($status = $request->query('accreditation_status')) {
            $query->where('accreditation_status', $status);
        }
        if ($device = $request->query('device_type')) {
            $query->where('device_type', $device);
        }
        if ($districtId = $request->query('district_id')) {
            $query->where('district_id', $districtId);
        }
        if ($epaId = $request->query('epa_id')) {
            $query->where('epa_id', $epaId);
        }

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['created_at', 'shop_name', 'owner_name', 'accreditation_status'];
        if (in_array($column, $allowedSorts, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->latest();
        }

        return $query;
    }

    /**
     * Paginated, filterable index. `?all=1` returns every row (form selects).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->filteredQuery($request);

        if ($request->boolean('all')) {
            return AgroDealerResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return AgroDealerResource::collection($query->paginate($perPage));
    }

    public function store(StoreAgroDealerRequest $request): JsonResponse
    {
        $dealer = $this->dealers->create($request->validated(), $request->user());

        return AgroDealerResource::make($dealer->load(['user', 'district.region', 'epa', 'suppliers']))
            ->response()
            ->setStatusCode(201);
    }

    public function show(AgroDealer $agroDealer): AgroDealerResource
    {
        return AgroDealerResource::make($agroDealer->load(['user', 'district.region', 'epa', 'suppliers']));
    }

    public function update(UpdateAgroDealerRequest $request, AgroDealer $agroDealer): AgroDealerResource
    {
        return AgroDealerResource::make(
            $this->dealers->update($agroDealer, $request->validated())->load(['user', 'district.region', 'epa', 'suppliers'])
        );
    }

    public function destroy(AgroDealer $agroDealer): JsonResponse
    {
        $this->dealers->delete($agroDealer);

        return response()->json(null, 204);
    }

    /**
     * Stream the filtered dealer set as CSV — mirrors what's on screen.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.dealers', null, ['filters' => $request->query()]);

        return $this->csv->stream($this->filteredQuery($request), [
            'Shop code' => fn (AgroDealer $d) => $d->shop_code,
            'Shop name' => fn (AgroDealer $d) => $d->shop_name,
            'Owner' => fn (AgroDealer $d) => $d->owner_name,
            'District' => fn (AgroDealer $d) => $d->district?->name,
            'District code' => fn (AgroDealer $d) => $d->district?->code,
            'Vote code' => fn (AgroDealer $d) => $d->district?->vote_code,
            'EPA' => fn (AgroDealer $d) => $d->epa?->name,
            'Device' => fn (AgroDealer $d) => $d->device_type,
            'Accreditation' => fn (AgroDealer $d) => $d->accreditation_status,
            'Agro-dealer' => fn (AgroDealer $d) => $d->suppliers->pluck('name')->implode('; '),
            'Linked user' => fn (AgroDealer $d) => $d->user?->email,
            'Registered at' => fn (AgroDealer $d) => $d->created_at,
        ], 'agro-dealers-'.now()->format('Y-m-d'));
    }
}
