<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\GroupVillageHead;
use App\Models\Region;
use App\Models\Section;
use App\Models\TraditionalAuthority;
use App\Models\Village;
use App\Services\ReferenceDataSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only lookup endpoints for the admin-unit cascade. Every operational
 * form (Group, Farmer, Dealer) uses these to drive its cascading dropdowns
 * — pick a district → load EPAs/TAs → pick a TA → load GVHs → pick a GVH
 * → load villages → pick a village → resolve sections.
 *
 * Responses are deliberately flat (no Resources): the frontend caches
 * these aggressively (process-wide hook), so the payload is just an array
 * of `{id, code, name}` objects. Pagination is off — these lists are small
 * enough at every level except villages, where the FE applies a type-ahead
 * filter on top of the cached set.
 */
class LocationLookupController extends Controller
{
    public function regions(): JsonResponse
    {
        return response()->json([
            'data' => Region::query()
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
        ]);
    }

    public function districts(Request $request): JsonResponse
    {
        $query = District::query()->orderBy('sort_order')->orderBy('name');
        if ($regionId = $request->string('region_id')->toString()) {
            $query->where('region_id', $regionId);
        }

        return response()->json([
            'data' => $query->get(['id', 'region_id', 'code', 'vote_code', 'name']),
        ]);
    }

    public function epas(Request $request): JsonResponse
    {
        $request->validate(['district_id' => ['required', 'uuid', 'exists:districts,id']]);

        return response()->json([
            'data' => ExtensionPlanningArea::query()
                ->where('district_id', $request->string('district_id'))
                ->orderBy('name')
                ->get(['id', 'district_id', 'code', 'name']),
        ]);
    }

    public function tas(Request $request): JsonResponse
    {
        $request->validate(['district_id' => ['required', 'uuid', 'exists:districts,id']]);

        return response()->json([
            'data' => TraditionalAuthority::query()
                ->where('district_id', $request->string('district_id'))
                ->orderBy('name')
                ->get(['id', 'district_id', 'code', 'name']),
        ]);
    }

    public function gvhs(Request $request): JsonResponse
    {
        $request->validate(['ta_id' => ['required', 'uuid', 'exists:traditional_authorities,id']]);

        return response()->json([
            'data' => GroupVillageHead::query()
                ->where('ta_id', $request->string('ta_id'))
                ->orderBy('name')
                ->get(['id', 'ta_id', 'code', 'name']),
        ]);
    }

    public function villages(Request $request): JsonResponse
    {
        $request->validate(['gvh_id' => ['required', 'uuid', 'exists:group_village_heads,id']]);

        return response()->json([
            'data' => Village::query()
                ->where('gvh_id', $request->string('gvh_id'))
                ->orderBy('name')
                ->get(['id', 'gvh_id', 'code', 'name']),
        ]);
    }

    public function sections(Request $request): JsonResponse
    {
        $request->validate(['epa_id' => ['required', 'uuid', 'exists:extension_planning_areas,id']]);

        return response()->json([
            'data' => Section::query()
                ->where('epa_id', $request->string('epa_id'))
                ->orderBy('name')
                ->get(['id', 'epa_id', 'code', 'name']),
        ]);
    }

    /**
     * Sections that serve the given village, via the section_village pivot.
     * Often returns 0–3 rows. The frontend uses this to narrow the section
     * dropdown after a village has been picked.
     */
    public function sectionsForVillage(Request $request): JsonResponse
    {
        $request->validate(['village_id' => ['required', 'uuid', 'exists:villages,id']]);

        /** @var Village $village */
        $village = Village::query()->findOrFail($request->string('village_id'));

        return response()->json([
            'data' => $village->sections()
                ->orderBy('name')
                ->get(['sections.id', 'sections.epa_id', 'sections.code', 'sections.name']),
        ]);
    }

    /**
     * The whole admin-unit tree in one response, for offline mirrors.
     *
     * The cascade endpoints above answer "what is under this parent" — right
     * for a dropdown, hopeless for a phone that must hold all 10k villages
     * before it walks into an EPA with no signal. This is the bulk form.
     *
     * `?district_id=` narrows it to one district's branch, which is what a
     * field officer actually needs and a fraction of the bytes. `?since=`
     * narrows it to rows touched after that instant — hand back the `cursor`
     * from the previous response. The payload is ETagged, so a poll that finds
     * nothing new costs a 304 and no body at all.
     *
     * Deletions cannot appear in a delta (no soft deletes on these tables), so
     * `totals` carries the full row count of every table on every response.
     * A client whose own counts disagree drops `since` and re-syncs.
     */
    public function sync(Request $request, ReferenceDataSyncService $sync): JsonResponse
    {
        $request->validate([
            'since' => ['nullable', 'date'],
            'district_id' => ['nullable', 'uuid', 'exists:districts,id'],
        ]);

        $raw = trim((string) $request->query('since', ''));
        $since = $raw === '' ? null : CarbonImmutable::parse($raw)->utc();

        $districtId = trim((string) $request->query('district_id', ''));
        $districtId = $districtId === '' ? null : $districtId;

        $etag = $sync->fingerprint($since, $districtId);

        // Ask the cheap question first. The fingerprint is a handful of counts
        // and max(updated_at)s; building the payload is thousands of rows. A
        // device that is already current never pays for the second one.
        $probe = new JsonResponse(null);
        $probe->setEtag($etag);
        if ($probe->isNotModified($request)) {
            return $probe;
        }

        return (new JsonResponse($sync->build($since, $districtId)))->setEtag($etag);
    }
}
