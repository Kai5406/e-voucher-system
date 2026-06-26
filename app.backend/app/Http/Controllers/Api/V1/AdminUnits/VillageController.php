<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreVillageRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateVillageRequest;
use App\Http\Resources\AdminUnits\VillageResource;
use App\Models\Village;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class VillageController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        // Villages list is 10k+ rows — always server-paginated. Eager-load
        // the chain so list cells can show district / TA / GVH without
        // dropping into N+1.
        $query = Village::query()
            ->with(['groupVillageHead.traditionalAuthority.district'])
            ->withCount('sections');

        if ($gvhId = $request->query('gvh_id')) {
            $query->where('gvh_id', $gvhId);
        }
        if ($taId = $request->query('ta_id')) {
            $query->whereHas('groupVillageHead', fn ($q) => $q->where('ta_id', $taId));
        }
        if ($districtId = $request->query('district_id')) {
            $query->whereHas('groupVillageHead.traditionalAuthority',
                fn ($q) => $q->where('district_id', $districtId));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('code', $op, $like));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return VillageResource::collection($query->limit(500)->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return VillageResource::collection($query->paginate($perPage));
    }

    public function store(StoreVillageRequest $request): JsonResponse
    {
        $data = $request->validated();
        $sectionIds = $data['section_ids'] ?? [];
        unset($data['section_ids']);

        $village = Village::create($data);
        $this->units->logCreated($village);
        if (! empty($sectionIds)) {
            $village->sections()->sync($sectionIds);
        }
        $village->load(['groupVillageHead.traditionalAuthority.district', 'sections'])->loadCount('sections');

        return VillageResource::make($village)->response()->setStatusCode(201);
    }

    public function show(Village $village): VillageResource
    {
        return VillageResource::make(
            $village->load(['groupVillageHead.traditionalAuthority.district', 'sections'])->loadCount('sections'),
        );
    }

    public function update(UpdateVillageRequest $request, Village $village): VillageResource
    {
        $data = $request->validated();
        $sectionIds = $data['section_ids'] ?? null;
        unset($data['section_ids']);

        $this->units->save($village, $data);
        if ($sectionIds !== null) {
            $village->sections()->sync($sectionIds);
        }
        $village->load(['groupVillageHead.traditionalAuthority.district', 'sections'])->loadCount('sections');

        return VillageResource::make($village);
    }

    public function destroy(Village $village): JsonResponse
    {
        $this->units->deleteVillage($village);

        return response()->json(null, 204);
    }
}
