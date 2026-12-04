<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BulkDeleteFarmersRequest;
use App\Http\Requests\Api\V1\BulkValidateFarmersRequest;
use App\Http\Requests\Api\V1\ChangeFarmerValidationRequest;
use App\Http\Requests\Api\V1\StoreFarmerRequest;
use App\Http\Requests\Api\V1\UpdateFarmerRequest;
use App\Http\Resources\FarmerResource;
use App\Models\Farmer;
use App\Models\RecapturePermit;
use App\Services\AllocationStatusService;
use App\Services\Auditor;
use App\Services\BiometricService;
use App\Services\CsvExporter;
use App\Services\FarmerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FarmerController extends Controller
{
    /**
     * What every farmer payload carries. `rosterEntry` is the line of PMU's
     * list the person was matched to: the farmer record exists to validate
     * that list, so the two are shown together.
     */
    private const RELATIONS = ['group.district', 'group.epa', 'traditionalAuthority', 'groupVillageHead', 'village', 'section.extensionPlanningArea', 'rosterEntry'];

    public function __construct(
        private readonly FarmerService $farmers,
        private readonly AllocationStatusService $allocationStatus,
        private readonly CsvExporter $csv,
    ) {}

    /**
     * Build the filterable + sortable query that both `index()` and `export()`
     * draw from, so a CSV always mirrors what the user sees in the table.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = Farmer::query()->with(self::RELATIONS);

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            // PostgreSQL has ilike; SQLite (tests) is case-insensitive on like by default.
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('full_name', $op, $like)
                    ->orWhere('national_id', $op, $like)
                    ->orWhere('farmer_code', $op, $like)
                    ->orWhere('phone', $op, $like)
                    ->orWhereHas('group', fn ($g) => $g->where('name', $op, $like));
            });
        }

        if ($status = $request->query('validation_status')) {
            $query->where('validation_status', $status);
        }
        if ($gender = $request->query('gender')) {
            $query->where('gender', $gender);
        }
        if ($groupId = $request->query('group_id')) {
            $query->where('group_id', $groupId);
        }
        // Place filters. A farmer sits where their group (the FO) sits.
        if ($districtId = $request->query('district_id')) {
            $query->whereHas('group', fn ($g) => $g->where('district_id', $districtId));
        }
        if ($epaId = $request->query('epa_id')) {
            $query->whereHas('group', fn ($g) => $g->where('epa_id', $epaId));
        }

        // The fingerprint desk's queue: people the handset verified without
        // the fingers the programme needs, because its scanner would not read
        // or the officer sent them to the desk on purpose.
        // Also somebody whose fingers the office allowed to be taken again:
        // they may have a full set on file, of the wrong person.
        if ($request->query('fingers') === 'pending') {
            $query->where(fn (Builder $q) => $q
                ->has('fingerprints', '<', app(BiometricService::class)->requiredFingers())
                ->orWhereHas('recapturePermits', fn ($p) => $p->active()
                    ->whereJsonContains('scope', RecapturePermit::FINGERPRINTS)
                    ->whereNull('done->'.RecapturePermit::FINGERPRINTS)));
        }
        if ($request->query('fingers') === 'none') {
            $query->doesntHave('fingerprints');
        }

        // SAPP's decision list. A person verified in the field who is not on
        // PMU's list is still captured; this is where somebody decides.
        // `no` is both of the next two together: still to check, and checked
        // and found not on the list.
        match ($request->query('on_list')) {
            'yes' => $query->whereHas('rosterEntry'),
            'no' => $query->whereDoesntHave('rosterEntry'),
            'to_check' => $query->whereDoesntHave('rosterEntry')->whereNull('roster_checked_at'),
            'not_on' => $query->whereDoesntHave('rosterEntry')->whereNotNull('roster_checked_at'),
            default => null,
        };

        // Redone after verification, or allowed to be and still open.
        match ($request->query('recapture')) {
            'done' => $query->where('recapture_count', '>', 0),
            'field' => $query->whereHas('recapturePermits', fn ($p) => $p->where('self_granted', true)),
            'web' => $query->whereHas('revisions', fn ($r) => $r->where('source', 'WEB')),
            'open' => $query->whereHas('recapturePermits', fn ($p) => $p->active()),
            default => null,
        };

        // A date from the console is a Malawi date. Its midnight is 22:00 UTC
        // the day before, and created_at is UTC: read as UTC, "today" lost
        // everybody verified between midnight and 2 a.m. (2026-11-26).
        if ($since = $request->query('since')) {
            $zone = config('app.display_timezone', 'Africa/Blantyre');
            $query->where('created_at', '>=', Carbon::parse($since, $zone)->startOfDay()->utc());
        }

        $query->withCount('fingerprints');
        $query->withExists(['revisions as edited_on_web' => fn ($r) => $r->where('source', 'WEB')]);

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['created_at', 'updated_at', 'full_name', 'farmer_code', 'validation_status', 'age', 'phone'];
        if (in_array($column, $allowedSorts, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->latest();
        }

        return $query;
    }

    /**
     * Paginated, filterable index. `?all=1` falls back to returning every row
     * — used by selects/exports that genuinely need the full list.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->filteredQuery($request);

        if ($request->boolean('all')) {
            $farmers = $query->get();
            $statuses = $this->allocationStatus->statusesFor($farmers);
            $farmers->each(fn (Farmer $f) => $f->setAttribute(
                'allocation_status',
                $statuses[$f->id] ?? AllocationStatusService::NONE,
            ));

            return FarmerResource::collection($farmers);
        }

        $perPage = (int) $request->query('per_page', 25);
        $perPage = max(1, min(100, $perPage));
        $paginator = $query->paginate($perPage);

        $statuses = $this->allocationStatus->statusesFor(collect($paginator->items()));
        foreach ($paginator->items() as $farmer) {
            $farmer->setAttribute(
                'allocation_status',
                $statuses[$farmer->id] ?? AllocationStatusService::NONE,
            );
        }

        return FarmerResource::collection($paginator);
    }

    public function store(StoreFarmerRequest $request): JsonResponse
    {
        // A retry of an offline capture that already landed gets the original
        // farmer back, with 200 rather than 201 so the device can tell the
        // difference between "created" and "you already had this".
        $replay = $request->replay();
        $farmer = $replay ?? $this->farmers->create($request->validated(), $request->user());

        return FarmerResource::make($farmer->load(self::RELATIONS))
            ->response()
            ->setStatusCode($replay === null ? 201 : 200);
    }

    public function show(Farmer $farmer): FarmerResource
    {
        $statuses = $this->allocationStatus->statusesFor(collect([$farmer]));
        $farmer->setAttribute('allocation_status', $statuses[$farmer->id] ?? AllocationStatusService::NONE);

        return FarmerResource::make($farmer
            ->load([...self::RELATIONS, 'registeredBy:id,name', 'validatedBy:id,name', 'rosterCheckedBy:id,name'])
            ->loadCount('fingerprints'));
    }

    public function update(UpdateFarmerRequest $request, Farmer $farmer): FarmerResource
    {
        return FarmerResource::make(
            $this->farmers->update($farmer, $request->validated())->load(self::RELATIONS)
        );
    }

    public function destroy(Farmer $farmer): JsonResponse
    {
        $this->farmers->delete($farmer);

        return response()->json(null, 204);
    }

    /**
     * Validate / Reject / Deregister a farmer (community-validation workflow).
     */
    public function changeValidation(ChangeFarmerValidationRequest $request, Farmer $farmer): FarmerResource
    {
        $updated = $this->farmers->changeValidation(
            $farmer,
            (string) $request->validated('status'),
            $request->validated('note'),
            $request->user(),
        );

        return FarmerResource::make($updated->load(self::RELATIONS));
    }

    /**
     * Bulk-set validation status across many farmers in one call.
     */
    public function bulkValidate(BulkValidateFarmersRequest $request): JsonResponse
    {
        $updated = $this->farmers->bulkValidate(
            $request->validated('farmer_ids'),
            (string) $request->validated('status'),
            $request->validated('note'),
            $request->user(),
        );

        return response()->json([
            'data' => ['updated' => $updated],
        ]);
    }

    /**
     * Bulk-delete farmers.
     */
    public function bulkDelete(BulkDeleteFarmersRequest $request): JsonResponse
    {
        $deleted = $this->farmers->bulkDelete($request->validated('farmer_ids'));

        return response()->json([
            'data' => ['deleted' => $deleted],
        ]);
    }

    /**
     * Stream the filtered farmer set as CSV. Honours the same search / filter
     * query params as `index()` so the export matches what's on screen.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.farmers', null, ['filters' => $request->query()]);

        return $this->csv->stream($this->filteredQuery($request), [
            'Code' => fn (Farmer $f) => $f->farmer_code,
            'Full name' => fn (Farmer $f) => $f->full_name,
            'National ID' => fn (Farmer $f) => $f->national_id,
            'Phone' => fn (Farmer $f) => $f->phone,
            'Gender' => fn (Farmer $f) => $f->gender,
            'Age' => fn (Farmer $f) => $f->age,
            'Household size' => fn (Farmer $f) => $f->household_size,
            'Farm size (ha)' => fn (Farmer $f) => $f->farm_size_ha,
            'Disability' => fn (Farmer $f) => $f->disability_status,
            'Group' => fn (Farmer $f) => $f->group?->name,
            'Group code' => fn (Farmer $f) => $f->group?->group_code,
            'District' => fn (Farmer $f) => $f->group?->district?->name,
            'District code' => fn (Farmer $f) => $f->group?->district?->code,
            'Vote code' => fn (Farmer $f) => $f->group?->district?->vote_code,
            'EPA' => fn (Farmer $f) => $f->group?->epa?->name,
            'TA' => fn (Farmer $f) => $f->traditionalAuthority?->name,
            'GVH' => fn (Farmer $f) => $f->groupVillageHead?->name,
            'Village' => fn (Farmer $f) => $f->village?->name,
            'Section' => fn (Farmer $f) => $f->section?->name,
            'Biometric ref' => fn (Farmer $f) => $f->biometric_ref,
            'Validation' => fn (Farmer $f) => $f->validation_status,
            'Validation note' => fn (Farmer $f) => $f->validation_note,
            'Office role' => fn (Farmer $f) => $f->office_role,
            'PMU list' => fn (Farmer $f) => $f->rosterStatus(),
            'PMU serial' => fn (Farmer $f) => $f->rosterEntry?->source_serial,
            'Fingerprints' => fn (Farmer $f) => $f->fingerprints_count,
            'Photo' => fn (Farmer $f) => filled($f->photo_path) ? 'Yes' : 'No',
            'Registered at' => fn (Farmer $f) => $f->created_at,
            'Updated at' => fn (Farmer $f) => $f->updated_at,
        ], 'farmers-'.now()->format('Y-m-d'));
    }
}
