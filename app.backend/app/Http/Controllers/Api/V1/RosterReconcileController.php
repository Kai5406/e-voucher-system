<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RosterEntryResource;
use App\Models\Farmer;
use App\Models\RosterEntry;
use App\Services\RosterReconcileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The matching queue on the console: verified farmers with no line on PMU's
 * list, each with the lines that might be theirs. See RosterReconcileService.
 */
class RosterReconcileController extends Controller
{
    public function __construct(private readonly RosterReconcileService $reconcile) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->reconcile->page(
            $request->query('district_id'),
            $request->query('search'),
            min((int) $request->query('per_page', 10), 25),
        );

        $page = $result['page'];

        return response()->json([
            'data' => collect($page->items())->map(fn (Farmer $farmer) => [
                'farmer' => $this->farmerRow($farmer),
                'candidates' => $this->candidateRows($result['candidates'][$farmer->getKey()] ?? []),
            ])->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'checked' => Farmer::query()->whereNotNull('roster_checked_at')->count(),
            ],
        ]);
    }

    /**
     * One farmer's case, for the page the farmers list links to: where they
     * stand against the list and, unless they are already matched, the lines
     * that might be theirs. A person marked not on the list still gets their
     * candidates, so the decision can be looked at again.
     */
    public function show(Farmer $farmer): JsonResponse
    {
        $farmer->load(['group', 'rosterEntry.farmer', 'rosterEntry.matchedBy', 'rosterCheckedBy']);
        $status = $farmer->rosterStatus();

        return response()->json([
            'data' => [
                'farmer' => $this->farmerRow($farmer),
                'status' => $status,
                'entry' => $farmer->rosterEntry === null ? null : new RosterEntryResource($farmer->rosterEntry),
                'checked' => $farmer->roster_checked_at === null ? null : [
                    'at' => $farmer->roster_checked_at->toIso8601String(),
                    'by' => $farmer->rosterCheckedBy?->name,
                    'note' => $farmer->roster_check_note,
                ],
                'candidates' => $status === Farmer::ROSTER_ON_LIST
                    ? []
                    : $this->candidateRows($this->reconcile->candidates($farmer)),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function farmerRow(Farmer $farmer): array
    {
        return [
            'id' => $farmer->id,
            'farmer_code' => $farmer->farmer_code,
            'full_name' => $farmer->full_name,
            'national_id' => $farmer->national_id,
            'gender' => $farmer->gender,
            'age' => $farmer->age,
            'has_photo' => $farmer->photo_path !== null,
            'created_at' => $farmer->created_at?->toIso8601String(),
            'group' => $farmer->group === null ? null : [
                'id' => $farmer->group->id,
                'name' => $farmer->group->name,
                'group_code' => $farmer->group->group_code,
            ],
        ];
    }

    /**
     * @param  list<array{entry: RosterEntry, score: int, reasons: list<string>}>  $candidates
     * @return list<array{score: int, reasons: list<string>, entry: RosterEntryResource}>
     */
    private function candidateRows(array $candidates): array
    {
        return array_map(fn (array $c) => [
            'score' => $c['score'],
            'reasons' => $c['reasons'],
            'entry' => new RosterEntryResource($c['entry']),
        ], $candidates);
    }

    public function confirm(Request $request, Farmer $farmer): RosterEntryResource
    {
        $data = $request->validate([
            'roster_entry_id' => ['required', 'uuid', 'exists:beneficiary_roster,id'],
            'note' => ['required', 'string', 'max:1000'],
        ], [
            'note.required' => 'Say why this line is the same person, for example "same name and FO; the list ID has a typing slip".',
        ]);

        $entry = $this->reconcile->confirm(
            RosterEntry::query()->findOrFail($data['roster_entry_id']),
            $farmer,
            $data['note'],
            $request->user(),
        );

        return new RosterEntryResource($entry->load(['farmer', 'matchedBy']));
    }

    public function notOnList(Request $request, Farmer $farmer): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        $this->reconcile->notOnList($farmer, $data['note'], $request->user());

        return response()->json(['message' => 'Marked as not on the list.']);
    }

    public function reopen(Request $request, Farmer $farmer): JsonResponse
    {
        $this->reconcile->reopen($farmer, $request->user());

        return response()->json(['message' => 'Back in the matching queue.']);
    }
}
