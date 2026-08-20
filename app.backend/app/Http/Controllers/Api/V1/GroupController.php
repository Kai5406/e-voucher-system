<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreGroupRequest;
use App\Http\Requests\Api\V1\UpdateGroupRequest;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Models\Voucher;
use App\Services\AllocationStatusService;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\GroupService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GroupController extends Controller
{
    public function __construct(
        private readonly GroupService $groups,
        private readonly CsvExporter $csv,
        private readonly AllocationStatusService $allocationStatus,
    ) {}

    /**
     * Build the shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = Group::query()
            // Office bearers ride along on every listing: at most three rows
            // per group, and the leadership badge needs them on every card.
            ->with(['district', 'epa', 'officeBearers'])
            ->withCount('farmers');

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('name', $op, $like)
                    ->orWhere('group_code', $op, $like)
                    // Finding a group by its chairperson's name still works;
                    // the name now lives on the member holding the office.
                    ->orWhereHas('officeBearers', fn ($f) => $f->where('full_name', $op, $like))
                    ->orWhereHas('district', fn ($d) => $d->where('name', $op, $like))
                    ->orWhereHas('epa', fn ($e) => $e->where('name', $op, $like));
            });
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($districtId = $request->query('district_id')) {
            $query->where('district_id', $districtId);
        }
        if ($epaId = $request->query('epa_id')) {
            $query->where('epa_id', $epaId);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($validation = $request->query('validation_status')) {
            $query->where('validation_status', $validation);
        }

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['created_at', 'name', 'status', 'type', 'validation_status'];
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
            return GroupResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return GroupResource::collection($query->paginate($perPage));
    }

    public function store(StoreGroupRequest $request): JsonResponse
    {
        // See FarmerController::store — a replayed offline capture answers 200
        // with the row the first attempt created.
        $replay = $request->replay();
        $group = $replay ?? $this->groups->create($request->validated(), $request->user());

        // A brand-new group has no members and therefore no leadership. Loading
        // the relation anyway is what makes the resource report every office as
        // vacant rather than omitting the keys and leaving the UI guessing.
        $group->load(['district', 'epa', 'officeBearers']);

        return GroupResource::make($group)
            ->response()
            ->setStatusCode($replay === null ? 201 : 200);
    }

    public function show(Group $group): GroupResource
    {
        $group->load(['district', 'epa', 'officeBearers'])
            ->loadCount('farmers')
            ->load(['farmers' => fn ($q) => $q->orderBy('full_name')]);

        // Hang allocation_status (FULL / PARTIAL / NONE) onto each member so
        // the Group view accordion can render a per-farmer voucher-state pill
        // without a second round-trip. Single grouped query under the hood.
        $statuses = $this->allocationStatus->statusesFor($group->farmers);
        $group->farmers->each(fn ($f) => $f->setAttribute(
            'allocation_status',
            $statuses[$f->id] ?? AllocationStatusService::NONE,
        ));

        // Programme-level rollup: how many redeemed vouchers across this
        // group's members (any season). Used in the stat strip.
        $farmerIds = $group->farmers->pluck('id')->all();
        $redeemed = empty($farmerIds) ? 0 : (int) Voucher::query()
            ->whereIn('farmer_id', $farmerIds)
            ->where('status', 'REDEEMED')
            ->count();
        $group->setAttribute('redeemed_vouchers_count', $redeemed);

        return GroupResource::make($group);
    }

    public function update(UpdateGroupRequest $request, Group $group): GroupResource
    {
        return GroupResource::make(
            $this->groups->update($group, $request->validated())
                ->load(['district', 'epa', 'officeBearers'])
        );
    }

    public function destroy(Group $group): JsonResponse
    {
        $this->groups->delete($group);

        return response()->json(null, 204);
    }

    /**
     * Officer-driven group validation (PENDING → VALIDATED). One-way; we
     * don't expose un-validation through the API.
     */
    public function validateGroup(Request $request, Group $group): GroupResource
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->groups->validateGroup(
            $group,
            $request->user(),
            $data['note'] ?? null,
        );

        return GroupResource::make($updated->load(['district', 'epa', 'officeBearers']));
    }

    /**
     * Stream the filtered group set as CSV — mirrors what's on screen.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.groups', null, ['filters' => $request->query()]);

        return $this->csv->stream($this->filteredQuery($request), [
            'Group code' => fn (Group $g) => $g->group_code,
            'Name' => fn (Group $g) => $g->name,
            'Type' => fn (Group $g) => $g->type,
            'District' => fn (Group $g) => $g->district?->name,
            'District code' => fn (Group $g) => $g->district?->code,
            'Vote code' => fn (Group $g) => $g->district?->vote_code,
            'EPA' => fn (Group $g) => $g->epa?->name,
            'Chairperson' => fn (Group $g) => $g->officeBearers->firstWhere('office_role', 'CHAIRPERSON')?->full_name,
            'Chairperson phone' => fn (Group $g) => $g->officeBearers->firstWhere('office_role', 'CHAIRPERSON')?->phone,
            'Secretary' => fn (Group $g) => $g->officeBearers->firstWhere('office_role', 'SECRETARY')?->full_name,
            'Secretary phone' => fn (Group $g) => $g->officeBearers->firstWhere('office_role', 'SECRETARY')?->phone,
            'Treasurer' => fn (Group $g) => $g->officeBearers->firstWhere('office_role', 'TREASURER')?->full_name,
            'Treasurer phone' => fn (Group $g) => $g->officeBearers->firstWhere('office_role', 'TREASURER')?->phone,
            'Status' => fn (Group $g) => $g->status,
            'Validation' => fn (Group $g) => $g->validation_status,
            'Members' => fn (Group $g) => $g->farmers_count,
            'Max members' => fn (Group $g) => $g->max_members,
            'Registered at' => fn (Group $g) => $g->created_at,
        ], 'groups-'.now()->format('Y-m-d'));
    }
}
