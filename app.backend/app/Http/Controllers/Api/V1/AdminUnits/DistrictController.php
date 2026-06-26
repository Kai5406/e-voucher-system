<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreDistrictRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateDistrictRequest;
use App\Http\Resources\AdminUnits\DistrictResource;
use App\Models\District;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class DistrictController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = District::query()
            ->with('region')
            ->withCount(['extensionPlanningAreas', 'traditionalAuthorities']);

        if ($regionId = $request->query('region_id')) {
            $query->where('region_id', $regionId);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q
                ->where('name', $op, $like)
                ->orWhere('code', $op, $like)
                ->orWhere('vote_code', $op, $like));
        }

        $query->orderBy('sort_order')->orderBy('name');

        if ($request->boolean('all')) {
            return DistrictResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return DistrictResource::collection($query->paginate($perPage));
    }

    public function store(StoreDistrictRequest $request): JsonResponse
    {
        $district = District::create($request->validated());
        $this->units->logCreated($district);
        $district->load('region')->loadCount(['extensionPlanningAreas', 'traditionalAuthorities']);

        return DistrictResource::make($district)->response()->setStatusCode(201);
    }

    public function show(District $district): DistrictResource
    {
        return DistrictResource::make(
            $district->load('region')->loadCount(['extensionPlanningAreas', 'traditionalAuthorities']),
        );
    }

    public function update(UpdateDistrictRequest $request, District $district): DistrictResource
    {
        $saved = $this->units->save($district, $request->validated());
        $saved->load('region')->loadCount(['extensionPlanningAreas', 'traditionalAuthorities']);

        return DistrictResource::make($saved);
    }

    public function destroy(District $district): JsonResponse
    {
        $this->units->deleteDistrict($district);

        return response()->json(null, 204);
    }
}
