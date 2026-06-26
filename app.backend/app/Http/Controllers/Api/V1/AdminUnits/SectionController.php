<?php

namespace App\Http\Controllers\Api\V1\AdminUnits;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminUnits\StoreSectionRequest;
use App\Http\Requests\Api\V1\AdminUnits\UpdateSectionRequest;
use App\Http\Resources\AdminUnits\SectionResource;
use App\Models\Section;
use App\Services\AdminUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class SectionController extends Controller
{
    public function __construct(private readonly AdminUnitService $units) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Section::query()
            ->with(['extensionPlanningArea.district'])
            ->withCount('villages');

        if ($epaId = $request->query('epa_id')) {
            $query->where('epa_id', $epaId);
        }
        if ($districtId = $request->query('district_id')) {
            $query->whereHas('extensionPlanningArea', fn ($q) => $q->where('district_id', $districtId));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('code', $op, $like));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return SectionResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return SectionResource::collection($query->paginate($perPage));
    }

    public function store(StoreSectionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $villageIds = $data['village_ids'] ?? [];
        unset($data['village_ids']);

        $section = Section::create($data);
        $this->units->logCreated($section);
        if (! empty($villageIds)) {
            $section->villages()->sync($villageIds);
        }
        $section->load(['extensionPlanningArea.district', 'villages'])->loadCount('villages');

        return SectionResource::make($section)->response()->setStatusCode(201);
    }

    public function show(Section $section): SectionResource
    {
        return SectionResource::make(
            $section->load(['extensionPlanningArea.district', 'villages'])->loadCount('villages'),
        );
    }

    public function update(UpdateSectionRequest $request, Section $section): SectionResource
    {
        $data = $request->validated();
        $villageIds = $data['village_ids'] ?? null;
        unset($data['village_ids']);

        $this->units->save($section, $data);
        if ($villageIds !== null) {
            $section->villages()->sync($villageIds);
        }
        $section->load(['extensionPlanningArea.district', 'villages'])->loadCount('villages');

        return SectionResource::make($section);
    }

    public function destroy(Section $section): JsonResponse
    {
        $this->units->deleteSection($section);

        return response()->json(null, 204);
    }
}
