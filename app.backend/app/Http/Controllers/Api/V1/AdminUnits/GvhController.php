<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreGvhRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateGvhRequest;
use App\Http\Resources\AdminUnits\GvhResource;
use App\Models\GroupVillageHead;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class GvhController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = GroupVillageHead::query()
            ->with(['traditionalAuthority.district'])
            ->withCount('villages');

        if ($taId = $request->query('ta_id')) {
            $query->where('ta_id', $taId);
        }
        // District filter routes through the TA — keeps the list useful on
        // a "browse by district" filter without needing to pick the TA first.
        if ($districtId = $request->query('district_id')) {
            $query->whereHas('traditionalAuthority', fn ($q) => $q->where('district_id', $districtId));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('code', $op, $like));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return GvhResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return GvhResource::collection($query->paginate($perPage));
    }

    public function store(StoreGvhRequest $request): JsonResponse
    {
        $gvh = GroupVillageHead::create($request->validated());
        $this->units->logCreated($gvh);
        $gvh->load(['traditionalAuthority.district'])->loadCount('villages');

        return GvhResource::make($gvh)->response()->setStatusCode(201);
    }

    public function show(GroupVillageHead $gvh): GvhResource
    {
        return GvhResource::make($gvh->load(['traditionalAuthority.district'])->loadCount('villages'));
    }

    public function update(UpdateGvhRequest $request, GroupVillageHead $gvh): GvhResource
    {
        $saved = $this->units->save($gvh, $request->validated());
        $saved->load(['traditionalAuthority.district'])->loadCount('villages');

        return GvhResource::make($saved);
    }

    public function destroy(GroupVillageHead $gvh): JsonResponse
    {
        $this->units->deleteGvh($gvh);

        return response()->json(null, 204);
    }
}
