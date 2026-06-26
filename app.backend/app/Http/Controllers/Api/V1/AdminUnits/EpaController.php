<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreEpaRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateEpaRequest;
use App\Http\Resources\AdminUnits\EpaResource;
use App\Models\ExtensionPlanningArea;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class EpaController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = ExtensionPlanningArea::query()
            ->with('district')
            ->withCount('sections');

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
            return EpaResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return EpaResource::collection($query->paginate($perPage));
    }

    public function store(StoreEpaRequest $request): JsonResponse
    {
        $epa = ExtensionPlanningArea::create($request->validated());
        $this->units->logCreated($epa);
        $epa->load('district')->loadCount('sections');

        return EpaResource::make($epa)->response()->setStatusCode(201);
    }

    public function show(ExtensionPlanningArea $epa): EpaResource
    {
        return EpaResource::make($epa->load('district')->loadCount('sections'));
    }

    public function update(UpdateEpaRequest $request, ExtensionPlanningArea $epa): EpaResource
    {
        $saved = $this->units->save($epa, $request->validated());
        $saved->load('district')->loadCount('sections');

        return EpaResource::make($saved);
    }

    public function destroy(ExtensionPlanningArea $epa): JsonResponse
    {
        $this->units->deleteEpa($epa);

        return response()->json(null, 204);
    }
}
