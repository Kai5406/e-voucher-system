<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreRegionRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateRegionRequest;
use App\Http\Resources\AdminUnits\RegionResource;
use App\Models\Region;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class RegionController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Region::query()->withCount('districts');

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('code', $op, $like));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return RegionResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return RegionResource::collection($query->paginate($perPage));
    }

    public function store(StoreRegionRequest $request): JsonResponse
    {
        $region = Region::create($request->validated());
        $this->units->logCreated($region);

        return RegionResource::make($region->loadCount('districts'))->response()->setStatusCode(201);
    }

    public function show(Region $region): RegionResource
    {
        return RegionResource::make($region->loadCount('districts'));
    }

    public function update(UpdateRegionRequest $request, Region $region): RegionResource
    {
        return RegionResource::make(
            $this->units->save($region, $request->validated())->loadCount('districts'),
        );
    }

    public function destroy(Region $region): JsonResponse
    {
        $this->units->deleteRegion($region);

        return response()->json(null, 204);
    }
}
