<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RosterMatchMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BindRosterEntryRequest;
use App\Http\Requests\Api\V1\DiscardRosterEntryRequest;
use App\Http\Requests\Api\V1\SuggestRosterMatchesRequest;
use App\Http\Resources\RosterEntryResource;
use App\Models\Farmer;
use App\Models\RosterEntry;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\RosterMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The roster, for the console and for the registration app.
 *
 * `suggest` is the one the field app lives on: the enumerator has just
 * scanned an ID card, and this answers "which of PMU's lines might this be,
 * and why". It ranks and explains; it never binds. Binding is `bind`, which
 * is always somebody's deliberate decision.
 */
class RosterController extends Controller
{
    public function __construct(private readonly RosterMatchService $matcher) {}

    /**
     * Candidates for the person in front of the enumerator.
     *
     * Each entry comes back with its score and the reasons behind it, so the
     * app can show "National ID matches exactly" rather than a bare number
     * the enumerator has to trust blindly.
     */
    public function suggest(SuggestRosterMatchesRequest $request): JsonResponse
    {
        $data = $request->validated();

        $suggestions = $this->matcher->suggest(
            $data['name'] ?? null,
            $data['national_id'] ?? null,
            $data['fo_code'] ?? null,
            $data['gender'] ?? null,
        );

        return response()->json([
            'data' => $suggestions->map(fn (array $scored) => [
                'score' => $scored['score'],
                'reasons' => $scored['reasons'],
                'entry' => new RosterEntryResource($scored['entry']->loadMissing('farmer')),
            ])->all(),
            'meta' => [
                // So the app can say "12 of 148 still to find in this FO"
                // without a second request.
                'progress' => $this->matcher->progress($data['fo_code'] ?? null),
            ],
        ]);
    }

    /**
     * Bind a farmer to a roster line.
     */
    public function bind(BindRosterEntryRequest $request): RosterEntryResource
    {
        $data = $request->validated();

        $entry = RosterEntry::query()->findOrFail($data['roster_entry_id']);
        $farmer = Farmer::query()->findOrFail($data['farmer_id']);

        $bound = $this->matcher->bind(
            $entry,
            $farmer,
            RosterMatchMethod::from($data['match_method']),
            $request->user(),
            $data['match_note'] ?? null,
        );

        return new RosterEntryResource($bound->load(['farmer', 'matchedBy']));
    }

    /**
     * Release a line. The farmer stays enrolled; only the claim is undone.
     */
    public function unbind(Request $request, RosterEntry $rosterEntry): RosterEntryResource
    {
        $reason = $request->string('reason')->toString();

        $released = $this->matcher->unbind($rosterEntry, $request->user(), $reason ?: null);

        return new RosterEntryResource($released);
    }

    /**
     * Set a line aside: a duplicate, somebody who moved away or died. Needs
     * a reason, because this is what makes a listed beneficiary vanish from
     * the worklist.
     */
    public function discard(DiscardRosterEntryRequest $request, RosterEntry $rosterEntry): RosterEntryResource
    {
        $discarded = $this->matcher->discard(
            $rosterEntry,
            $request->validated()['reason'],
            $request->user(),
        );

        return new RosterEntryResource($discarded);
    }

    /**
     * The one filtered roster query. The list and the export both read it, so
     * a file always holds what the screen shows.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = RosterEntry::query()->with(['farmer', 'section']);

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            // PostgreSQL has ilike; SQLite (tests) is case-insensitive on like.
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function (Builder $q) use ($like, $op) {
                $q->where('source_name', $op, $like)
                    ->orWhere('source_national_id', $op, $like)
                    ->orWhere('source_serial', $op, $like)
                    ->orWhere('source_fo_name', $op, $like);
            });
        }

        foreach (['match_state', 'source_fo_code', 'district_id', 'epa_id', 'section_id'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        // The cleaning worklist: the rows an officer has to do something about.
        if ($request->boolean('needs_attention')) {
            $query->where(function (Builder $q) {
                $q->whereNull('search_national_id')
                    ->orWhere('national_id_well_formed', false)
                    ->orWhereNull('section_id');
            });
        }

        return $query->orderBy('source_fo_code')->orderBy('source_row');
    }

    /**
     * Browse the roster. For the console's cleaning worklist.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return RosterEntryResource::collection(
            $this->filteredQuery($request)
                ->paginate(min((int) $request->query('per_page', 25), 100))
                ->withQueryString()
        );
    }

    /**
     * Stream the filtered roster as CSV. Same filters as the list.
     */
    public function export(Request $request, CsvExporter $csv): StreamedResponse
    {
        Auditor::log('export.roster', null, ['filters' => $request->query()]);

        return $csv->stream($this->filteredQuery($request), [
            'Serial' => fn (RosterEntry $r) => $r->source_serial,
            'Name' => fn (RosterEntry $r) => $r->source_name,
            'National ID' => fn (RosterEntry $r) => $r->source_national_id,
            'Gender' => fn (RosterEntry $r) => $r->source_gender,
            'District' => fn (RosterEntry $r) => $r->source_district,
            'EPA' => fn (RosterEntry $r) => $r->source_epa,
            'Section' => fn (RosterEntry $r) => $r->source_section,
            'FO code' => fn (RosterEntry $r) => $r->source_fo_code,
            'FO name' => fn (RosterEntry $r) => $r->source_fo_name,
            'Voucher number' => fn (RosterEntry $r) => $r->voucher_code,
            'Verified' => fn (RosterEntry $r) => $r->match_state?->value,
            'Farmer code' => fn (RosterEntry $r) => $r->farmer?->farmer_code,
        ], 'beneficiary-list-'.now()->format('Y-m-d'));
    }

    public function show(RosterEntry $rosterEntry): RosterEntryResource
    {
        return new RosterEntryResource($rosterEntry->load([
            'farmer' => fn ($q) => $q->with('group')->withCount('fingerprints'),
            'matchedBy',
            'section',
        ]));
    }

    /**
     * How much of PMU's list has been found, overall or for one FO.
     */
    public function progress(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->matcher->progress($request->query('fo_code')),
        ]);
    }
}
