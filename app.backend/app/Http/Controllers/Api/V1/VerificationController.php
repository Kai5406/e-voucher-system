<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RosterEntryResource;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Section;
use App\Rules\NationalId;
use App\Services\FoGroupService;
use App\Services\RecaptureService;
use App\Services\RosterMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The handset's half of field verification (2026-10-31).
 *
 * The officer scans a National ID card; the server says whether that person
 * is on PMU's list, and in which farmer organisation. Somebody who is not on
 * the list is still captured - SAPP decides about them later - so nothing
 * here refuses anybody. It answers two questions and leaves the deciding to
 * people.
 */
class VerificationController extends Controller
{
    public function __construct(
        private readonly FoGroupService $fos,
        private readonly RosterMatchService $matcher,
        private readonly RecaptureService $recapture,
    ) {}

    /**
     * The FOs in the officer's district, each with its group, for the
     * handset to keep offline. A person who is not on the list still joins
     * an FO, and the officer picks it from this.
     */
    public function fos(Request $request): JsonResponse
    {
        $rows = $this->fos->fos($request->query('district_id'));

        $groups = Group::query()
            ->whereIn('group_code', $rows->pluck('fo_code'))
            ->get(['id', 'group_code', 'language'])
            ->keyBy('group_code');

        $epas = ExtensionPlanningArea::query()->whereIn('id', $rows->pluck('epa_id')->filter())->pluck('name', 'id');
        $sections = Section::query()->whereIn('id', $rows->pluck('section_id')->filter())->pluck('name', 'id');

        return response()->json([
            'data' => $rows
                // An FO with no group yet is one whose list was loaded before
                // FO groups existed; `roster:fo-groups` fixes it. Leaving it
                // out is better than offering a choice that cannot be saved.
                ->filter(fn (object $fo) => $groups->has($fo->fo_code))
                ->map(fn (object $fo) => [
                    'group_id' => $groups[$fo->fo_code]->id,
                    'fo_code' => $fo->fo_code,
                    'fo_name' => $fo->fo_name,
                    'district_id' => $fo->district_id,
                    'epa_id' => $fo->epa_id,
                    'epa_name' => $epas[$fo->epa_id] ?? null,
                    'section_id' => $fo->section_id,
                    'section_name' => $sections[$fo->section_id] ?? null,
                    'language' => $groups[$fo->fo_code]->language?->value,
                    'members_on_list' => (int) $fo->members,
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Is the person whose card was just scanned on PMU's list?
     *
     * Two answers. `verified` is a beneficiary already captured under this
     * National ID: the officer must not capture them twice (that was the 422
     * of 2026-10-30, a person typed on the console and then scanned in the
     * field). `candidates` are the lines of the list that could be them, best
     * first. Nothing is bound here; the officer confirms, and the bind rides
     * on the push like it always has.
     */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'national_id' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:180'],
            'gender' => ['nullable', 'string', 'max:20'],
        ]);

        $nationalId = NationalId::normalise($data['national_id']);

        $already = Farmer::query()
            ->where('national_id', $nationalId)
            ->with('group:id,name,group_code')
            ->withCount('fingerprints')
            ->first();

        $candidates = $this->matcher->suggest($data['name'] ?? null, $nationalId, null, $data['gender'] ?? null);

        $groups = Group::query()
            ->whereIn('group_code', $candidates->map(fn (array $c) => $c['entry']->source_fo_code)->filter())
            ->pluck('id', 'group_code');

        return response()->json([
            'data' => [
                'verified' => $already === null ? null : [
                    'farmer_id' => $already->id,
                    'farmer_code' => $already->farmer_code,
                    'full_name' => $already->full_name,
                    'fo_name' => $already->group?->name,
                    'group_id' => $already->group_id,
                    'verified_at' => $already->created_at?->toIso8601String(),
                    'has_photo' => filled($already->photo_path),
                    'fingerprint_count' => $already->fingerprints_count,
                    // Set when the office allowed this record to be redone:
                    // the phone then recaptures instead of refusing.
                    'recapture' => $this->recaptureOf($already),
                ],
                'candidates' => $candidates->map(fn (array $scored) => [
                    'score' => $scored['score'],
                    'reasons' => $scored['reasons'],
                    'group_id' => $groups[$scored['entry']->source_fo_code] ?? null,
                    'entry' => new RosterEntryResource($scored['entry']),
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * "Restore my work": every farmer this officer verified, for a phone that
     * lost its data. Paged, oldest first, and `since` (an updated_at) lets a
     * phone fetch only what changed. Never a photo or a template: only that
     * they are on file.
     */
    public function myRecords(Request $request): JsonResponse
    {
        $page = Farmer::query()
            ->where('registered_by_id', $request->user()->getKey())
            ->when($request->query('since'), fn ($q, $since) => $q->where('updated_at', '>', Carbon::parse((string) $since)))
            ->with(['group:id,name,group_code', 'rosterEntry:id,farmer_id,source_serial,match_method'])
            ->withCount('fingerprints')
            ->orderBy('updated_at')
            ->orderBy('id')
            ->paginate(min(500, max(1, (int) $request->query('per_page', 200))));

        return response()->json([
            'data' => collect($page->items())->map(fn (Farmer $f) => [
                'id' => $f->id,
                'farmer_code' => $f->farmer_code,
                'client_reference' => $f->client_reference,
                'group_id' => $f->group_id,
                'group_name' => $f->group?->name,
                'group_code' => $f->group?->group_code,
                'ta_id' => $f->ta_id,
                'gvh_id' => $f->gvh_id,
                'village_id' => $f->village_id,
                'section_id' => $f->section_id,
                'full_name' => $f->full_name,
                'national_id' => $f->national_id,
                'phone' => $f->phone,
                'phone_belongs_to' => $f->phone_belongs_to?->value,
                'phone_owner_name' => $f->phone_owner_name,
                'language' => $f->language?->value,
                'gender' => $f->gender,
                'age' => $f->age,
                'household_size' => $f->household_size,
                'farm_size_ha' => $f->farm_size_ha,
                'disability_status' => $f->disability_status,
                'office_role' => $f->office_role,
                'roster_entry_id' => $f->rosterEntry?->id,
                'roster_serial' => $f->rosterEntry?->source_serial,
                'roster_match_method' => $f->rosterEntry?->match_method?->value,
                'gps_lat' => $f->gps_lat,
                'gps_lng' => $f->gps_lng,
                'has_photo' => filled($f->photo_path),
                'photo_captured_at' => $f->photo_captured_at?->toIso8601String(),
                'fingerprint_count' => $f->fingerprints_count,
                'created_at' => $f->created_at?->toIso8601String(),
                'updated_at' => $f->updated_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function recaptureOf(Farmer $farmer): ?array
    {
        $permit = $this->recapture->activeFor($farmer);

        return $permit === null ? null : [
            'permit_id' => $permit->id,
            'scope' => $permit->scope,
            'reason' => $permit->reason,
            'granted_by' => $permit->grantedBy?->name,
            'expires_at' => $permit->expires_at?->toIso8601String(),
        ];
    }
}
