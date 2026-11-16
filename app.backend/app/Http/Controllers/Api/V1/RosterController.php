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
use App\Services\RosterMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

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
     * Browse the roster. For the console's cleaning worklist.
     */
    public function index(Request $request): AnonymousResourceCollection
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

        return RosterEntryResource::collection(
            $query->orderBy('source_fo_code')->orderBy('source_row')
                ->paginate(min((int) $request->query('per_page', 25), 100))
                ->withQueryString()
        );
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
