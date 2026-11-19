<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Http\Controllers\Controller;
use App\Models\RemoteCaptureRequest;
use App\Models\RemoteCaptureStation;
use App\Services\RemoteCaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Send to PC". The PC side (station, waiting list, complete) and the handset
 * side (pair, request, collect). Both need farmers.enrol_biometrics: either
 * end is taking somebody's fingerprints. See RemoteCaptureService.
 */
class RemoteCaptureController extends Controller
{
    public function __construct(private readonly RemoteCaptureService $remote) {}

    // ── PC ──────────────────────────────────────────────────────────────────

    /** This officer's open station, if any, with its code and paired phones. */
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
            'data' => $this->remote->waiting($station)->map(function (RemoteCaptureRequest $r) use ($request): array {
                // No photo from the phone (a fingers-only recapture): the one
                // on file stands in, and the PC says so.
                $onFile = filled($r->photo) ? null : $this->remote->photoOnFile($r, $request->user());

                return [
                    'id' => $r->id,
                    'full_name' => $r->full_name,
                    'national_id' => $r->national_id,
                    'fingers' => $r->fingers,
                    'photo' => $r->photo ?? $onFile,
                    'photo_source' => filled($r->photo) ? 'HANDSET' : ($onFile !== null ? 'ON_FILE' : null),
                    'requested_by' => $r->requestedBy?->name,
                    'requested_at' => $r->created_at?->toIso8601String(),
                    'expires_at' => $r->expires_at->toIso8601String(),
                ];
            })->values()->all(),
        ]);
    }

    public function complete(Request $request, RemoteCaptureRequest $remoteRequest): JsonResponse
    {
        $this->ownStation($request, $remoteRequest->station);

        $data = $request->validate([
            'face_confirmed' => ['required', 'boolean'],
            'captures' => ['required', 'array', 'min:1', 'max:10'],
            'captures.*.finger' => ['required', Rule::enum(FingerPosition::class)],
            'captures.*.template' => ['required', 'string'],
            'captures.*.template_format' => ['required', Rule::enum(TemplateFormat::class)],
            'captures.*.quality' => ['nullable', 'integer', 'min:0', 'max:100'],
            'captures.*.device_model' => ['nullable', 'string', 'max:40'],
            'captures.*.device_serial' => ['nullable', 'string', 'max:64'],
        ]);

        $this->remote->complete($remoteRequest, $request->user(), $data['captures'], (bool) $data['face_confirmed']);

        return response()->json(['data' => ['status' => RemoteCaptureRequest::COMPLETED]]);
    }

    // ── Handset ─────────────────────────────────────────────────────────────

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
            'full_name' => ['required', 'string', 'max:255'],
            'national_id' => ['required', 'string', 'max:32'],
            'photo' => ['nullable', 'string', 'max:'.RemoteCaptureService::MAX_PHOTO_CHARS],
            'fingers' => ['required', 'array', 'min:1', 'max:10'],
            'fingers.*' => [Rule::enum(FingerPosition::class)],
        ]);

        $station = RemoteCaptureStation::query()->find($data['station_id']);
        abort_if($station === null, 422, 'That PC is no longer available. Pair again with the code on the PC screen.');

        $remoteRequest = $this->remote->request($station, $request->user(), $data);

        return response()->json(['data' => [
            'id' => $remoteRequest->id,
            'status' => $remoteRequest->status,
            'expires_at' => $remoteRequest->expires_at->toIso8601String(),
        ]], 201);
    }

    public function show(Request $request, RemoteCaptureRequest $remoteRequest): JsonResponse
    {
        abort_unless($remoteRequest->requested_by_id === $request->user()->getKey(), 403);

        return response()->json(['data' => $this->remote->collect($remoteRequest, $request->user())]);
    }

    public function cancel(Request $request, RemoteCaptureRequest $remoteRequest): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $remoteRequest->requested_by_id === $user->getKey()
                || $remoteRequest->station?->user_id === $user->getKey(),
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
