<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RecaptureFarmerRequest;
use App\Http\Resources\FarmerResource;
use App\Models\Farmer;
use App\Models\FarmerRevision;
use App\Models\RecapturePermit;
use App\Services\RecaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Controlled recapture on the console and the phone. See RecaptureService.
 */
class RecaptureController extends Controller
{
    public function __construct(private readonly RecaptureService $recapture) {}

    /**
     * The trail for one farmer: every permit, and every part redone.
     */
    public function show(Farmer $farmer): JsonResponse
    {
        $permits = RecapturePermit::query()
            ->where('farmer_id', $farmer->getKey())
            ->with(['grantedBy:id,name', 'closedBy:id,name'])
            ->latest('granted_at')
            ->get();

        $revisions = FarmerRevision::query()
            ->where('farmer_id', $farmer->getKey())
            ->with('actor:id,name')
            ->latest('created_at')
            ->get();

        return response()->json([
            'data' => [
                'active' => $permits->first(fn (RecapturePermit $p) => $p->isActive()) === null
                    ? null
                    : $this->permit($permits->first(fn (RecapturePermit $p) => $p->isActive())),
                'permits' => $permits->map(fn (RecapturePermit $p) => $this->permit($p))->all(),
                'revisions' => $revisions->map(fn (FarmerRevision $r) => [
                    'id' => $r->id,
                    'part' => $r->part,
                    'source' => $r->source,
                    'device' => $r->device,
                    'changes' => $r->changes,
                    'permit_id' => $r->recapture_permit_id,
                    'by' => $r->actor?->name,
                    'at' => $r->created_at?->toIso8601String(),
                ])->all(),
            ],
        ]);
    }

    public function grant(Request $request, Farmer $farmer): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'array', 'min:1'],
            'scope.*' => ['string', Rule::in(RecapturePermit::PARTS)],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Say what was wrong, for example "photo of the wrong person".',
        ]);

        $permit = $this->recapture->grant($farmer, $data['scope'], $data['reason'], $request->user());

        return response()->json(['data' => $this->permit($permit->load('grantedBy:id,name'))], 201);
    }

    /**
     * The field officer starts a recapture themselves, from the phone, for a
     * person in front of them. Flagged as started in the field; the trail is
     * the same as for one the office allowed.
     */
    public function startInField(Request $request, Farmer $farmer): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'array', 'min:1'],
            'scope.*' => ['string', Rule::in(RecapturePermit::PARTS)],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Say what was wrong, for example "name typed wrong".',
        ]);

        $permit = $this->recapture->grant($farmer, $data['scope'], $data['reason'], $request->user(), selfGranted: true);

        return response()->json(['data' => [
            'permit_id' => $permit->id,
            'scope' => $permit->scope,
            'reason' => $permit->reason,
            'granted_by' => $request->user()->name,
            'expires_at' => $permit->expires_at?->toIso8601String(),
        ]], 201);
    }

    public function revoke(Request $request, RecapturePermit $permit): JsonResponse
    {
        return response()->json(['data' => $this->permit($this->recapture->revoke($permit, $request->user()))]);
    }

    /**
     * Redo the details from the phone (or the console), under a permit.
     */
    public function details(RecaptureFarmerRequest $request, Farmer $farmer): FarmerResource
    {
        $permit = $this->recapture->permitFor($farmer, $request->validated('recapture_permit_id'), RecapturePermit::DETAILS);

        $saved = $this->recapture->recaptureDetails(
            $farmer,
            $permit,
            $request->validated(),
            $request->user(),
            $request->filled('device') ? 'HANDSET' : 'WEB',
            $request->validated('device'),
        );

        return FarmerResource::make($saved->load(['group.district', 'group.epa', 'rosterEntry']));
    }

    /**
     * @return array<string, mixed>
     */
    private function permit(RecapturePermit $permit): array
    {
        return [
            'id' => $permit->id,
            'scope' => $permit->scope,
            'done' => array_values(array_intersect(RecapturePermit::PARTS, array_keys($permit->done ?? []))),
            'reason' => $permit->reason,
            'self_granted' => (bool) $permit->self_granted,
            'granted_by' => $permit->grantedBy?->name,
            'granted_at' => $permit->granted_at?->toIso8601String(),
            'expires_at' => $permit->expires_at?->toIso8601String(),
            'active' => $permit->isActive(),
            'closed_at' => $permit->closed_at?->toIso8601String(),
            'close_reason' => $permit->close_reason,
            'closed_by' => $permit->closedBy?->name,
        ];
    }
}
