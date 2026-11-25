<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FingerPosition;
use App\Http\Controllers\Controller;
use App\Models\RemoteCaptureRequest;
use App\Models\RemoteCaptureStation;
use App\Services\RemoteCaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Send to PC" for the dealer's counter: the phone's scanner has failed, so
 * a paired PC checks the person collecting instead. Both ends need
 * redemptions.create: each is working the counter. The PC also needs
 * farmers.verify_identity to fetch the templates it matches against.
 *
 * Stations and pairings are the field desk's own (RemoteCaptureService); the
 * requests are of kind VERIFY, and each desk only ever sees its own kind.
 */
class RemoteVerifyController extends Controller
{
    public function __construct(private readonly RemoteCaptureService $remote) {}

    // ── PC ──────────────────────────────────────────────────────────────────

    public function station(Request $request): JsonResponse
    {
        $station = RemoteCaptureStation::query()
            ->where('user_id', $request->user()->getKey())
            ->whereNull('closed_at')
            ->latest()
            ->first();

        return response()->json(['data' => $station ? $this->stationPayload($station) : null]);
    }

    public function open(Request $request): JsonResponse
    {
        $data = $request->validate(['label' => ['nullable', 'string', 'max:80']]);
        $station = $this->remote->openStation($request->user(), $data['label'] ?? null);

        return response()->json(['data' => $this->stationPayload($station)], 201);
    }

    public function close(Request $request, RemoteCaptureStation $station): JsonResponse
    {
        $this->ownStation($request, $station);
        $this->remote->closeStation($station, $request->user());

        return response()->json(['data' => ['closed' => true]]);
    }

    public function waiting(Request $request, RemoteCaptureStation $station): JsonResponse
    {
        $this->ownStation($request, $station);

        return response()->json([
            'data' => $this->remote->waiting($station, RemoteCaptureRequest::VERIFY)
                ->map(fn (RemoteCaptureRequest $r): array => [
                    'id' => $r->id,
                    'farmer_id' => $r->farmer_id,
                    'full_name' => $r->full_name,
                    // The last four only: enough to tell two namesakes
                    // apart, not enough to copy.
                    'national_id_tail' => $r->national_id !== '' ? substr($r->national_id, -4) : null,
                    'voucher_code' => $r->voucher_code,
                    'requested_by' => $r->requestedBy?->name,
                    'requested_at' => $r->created_at?->toIso8601String(),
                    'expires_at' => $r->expires_at->toIso8601String(),
                ])->values()->all(),
        ]);
    }

    public function complete(Request $request, RemoteCaptureRequest $remoteRequest): JsonResponse
    {
        $this->ownStation($request, $remoteRequest->station);

        $data = $request->validate([
            'verification_ticket_id' => ['required', 'uuid'],
            'verification_score' => ['required', 'integer', 'min:0', 'max:1000'],
            'verification_finger' => ['required', Rule::enum(FingerPosition::class)],
        ]);

        $this->remote->completeVerify(
            $remoteRequest,
            $request->user(),
            $data['verification_ticket_id'],
            (int) $data['verification_score'],
            $data['verification_finger'],
        );

        return response()->json(['data' => ['status' => RemoteCaptureRequest::COMPLETED]]);
    }

    // ── Phone ───────────────────────────────────────────────────────────────

    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $station = $this->remote->pair($request->user(), $data['code']);

        return response()->json(['data' => [
            'station_id' => $station->id,
            'label' => $station->label,
            'officer' => $station->user?->name,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'station_id' => ['required', 'uuid'],
            'client_reference' => ['required', 'string', 'max:64'],
            'farmer_id' => ['required', 'uuid'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
        ]);

        $station = RemoteCaptureStation::query()->find($data['station_id']);
        abort_if($station === null, 422, 'That PC is no longer available. Pair again with the code on the PC screen.');

        $remoteRequest = $this->remote->requestVerify($station, $request->user(), $data);

        return response()->json(['data' => [
            'id' => $remoteRequest->id,
            'status' => $remoteRequest->status,
            'expires_at' => $remoteRequest->expires_at->toIso8601String(),
        ]], 201);
    }

    public function show(Request $request, RemoteCaptureRequest $remoteRequest): JsonResponse
    {
        abort_unless(
            $remoteRequest->kind === RemoteCaptureRequest::VERIFY
                && $remoteRequest->requested_by_id === $request->user()->getKey(),
            403,
        );

        return response()->json(['data' => $this->remote->collect($remoteRequest, $request->user())]);
    }

    public function cancel(Request $request, RemoteCaptureRequest $remoteRequest): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $remoteRequest->kind === RemoteCaptureRequest::VERIFY
                && ($remoteRequest->requested_by_id === $user->getKey()
                    || $remoteRequest->station?->user_id === $user->getKey()),
            403,
        );

        $this->remote->cancel($remoteRequest, $user);

        return response()->json(['data' => ['status' => $remoteRequest->fresh()->status]]);
    }

    private function ownStation(Request $request, ?RemoteCaptureStation $station): void
    {
        abort_unless($station !== null && $station->user_id === $request->user()->getKey(), 403);
    }

    /** @return array<string, mixed> */
    private function stationPayload(RemoteCaptureStation $station): array
    {
        $live = $station->pair_code_expires_at?->isFuture();

        return [
            'id' => $station->id,
            'label' => $station->label,
            'pair_code' => $live ? $station->pair_code : null,
            'pair_code_expires_at' => $live ? $station->pair_code_expires_at->toIso8601String() : null,
            'paired' => $station->pairings()
                ->whereNull('revoked_at')
                ->with('user:id,name')
                ->get()
                ->map(fn ($p) => ['name' => $p->user?->name, 'paired_at' => $p->created_at?->toIso8601String()])
                ->all(),
        ];
    }
}
