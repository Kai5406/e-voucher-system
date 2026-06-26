<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreTaRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateTaRequest;
use App\Http\Resources\AdminUnits\TaResource;
use App\Models\TraditionalAuthority;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class TaController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = TraditionalAuthority::query()
            ->with('district')
            ->withCount('groupVillageHeads');

        if ($districtId = $request->query('district_id')) {
            $query->where('district_id', $districtId);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('code', $op, $like));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return TaResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return TaResource::collection($query->paginate($perPage));
    }

    public function store(StoreTaRequest $request): JsonResponse
    {
        $ta = TraditionalAuthority::create($request->validated());
        $this->units->logCreated($ta);
        $ta->load('district')->loadCount('groupVillageHeads');

        return TaResource::make($ta)->response()->setStatusCode(201);
    }

    public function show(TraditionalAuthority $ta): TaResource
    {
        return TaResource::make($ta->load('district')->loadCount('groupVillageHeads'));
    }

    public function update(UpdateTaRequest $request, TraditionalAuthority $ta): TaResource
    {
        $saved = $this->units->save($ta, $request->validated());
        $saved->load('district')->loadCount('groupVillageHeads');

        return TaResource::make($saved);
    }

    public function destroy(TraditionalAuthority $ta): JsonResponse
    {
        $this->units->deleteTa($ta);

        return response()->json(null, 204);
    }
}
