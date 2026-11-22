<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FingerPosition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreFingerprintRequest;
use App\Http\Requests\Api\V1\StoreFingerprintSetRequest;
use App\Http\Resources\FarmerFingerprintResource;
use App\Models\Farmer;
use App\Models\RecapturePermit;
use App\Services\BiometricService;
use App\Services\RecaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A beneficiary's fingerprints.
 *
 * Note what is missing: there is no endpoint here that returns a template.
 * Everything below reports *that* a finger is on file, how good the capture
 * was and when it was taken, and never the bytes. Verification at a redemption
 * counter needs the template on a device, and that is a separate decision with
 * its own permission — not something to leak through an enrolment API.
 */
class FarmerFingerprintController extends Controller
{
    public function __construct(
        private readonly BiometricService $biometrics,
        private readonly RecaptureService $recapture,
    ) {}

    /**
     * What is on file for this beneficiary, plus where enrolment stands.
     */
    public function index(Farmer $farmer): JsonResponse
    {
        return response()->json([
            'data' => FarmerFingerprintResource::collection(
                $this->biometrics->onFile($farmer)
            )->resolve(),
            'meta' => $this->biometrics->status($farmer),
        ]);
    }

    /**
     * Store a capture. Replaces whatever was on file for that finger.
     */
    public function store(StoreFingerprintRequest $request, Farmer $farmer): JsonResponse
    {
        $data = $request->validated();
        $permitId = $data['recapture_permit_id'] ?? null;
        unset($data['recapture_permit_id']);

        $print = DB::transaction(function () use ($farmer, $data, $permitId, $request) {
            if ($permitId === null) {
                return $this->biometrics->capture($farmer, $data, $request->user());
            }

            $permit = $this->recapture->permitFor($farmer, $permitId, RecapturePermit::FINGERPRINTS);
            $this->recapture->clearFingersOnce($farmer, $permit, $request->user(), $data['captured_via'] ?? 'HANDSET', $data['device_serial'] ?? null);
            $print = $this->biometrics->capture($farmer, [...$data, 'recapture_allowed' => true], $request->user());
            $this->recapture->fingerSaved($farmer, $permit);

            return $print;
        });

        return response()->json([
            'data' => new FarmerFingerprintResource($print),
            'meta' => $this->biometrics->status($farmer->fresh()),
        ], 201);
    }

    /**
     * Store several captures together, all or none. See
     * {@see StoreFingerprintSetRequest} for why.
     *
     * Under a recapture permit the old set is cleared and replaced by this
     * one, and the set must hold every required finger: a recapture that
     * left the beneficiary short of fingers is refused and changes nothing.
     * Without a permit each finger replaces only its own row, and replacing
     * one already on file needs farmers.recapture_biometrics, as for one.
     */
    public function storeSet(StoreFingerprintSetRequest $request, Farmer $farmer): JsonResponse
    {
        $data = $request->validated();
        $permitId = $data['recapture_permit_id'] ?? null;
        $shared = Arr::only($data, ['captured_at', 'captured_via', 'identity_check']);
        $user = $request->user();

        $prints = DB::transaction(function () use ($farmer, $data, $permitId, $shared, $user) {
            $permit = $permitId === null
                ? null
                : $this->recapture->permitFor($farmer, $permitId, RecapturePermit::FINGERPRINTS);

            if ($permit !== null) {
                $this->recapture->clearFingersOnce($farmer, $permit, $user, $shared['captured_via'] ?? 'HANDSET', $data['fingers'][0]['device_serial'] ?? null);
            }

            $prints = [];
            foreach ($data['fingers'] as $finger) {
                $prints[] = $this->biometrics->capture(
                    $farmer,
                    [...$shared, ...$finger, 'recapture_allowed' => $permit !== null],
                    $user,
                );
            }

            if ($permit !== null) {
                if (! $this->biometrics->isEnrolled($farmer)) {
                    throw ValidationException::withMessages([
                        'fingers' => 'A recapture replaces every finger on file. Take all '
                            .$this->biometrics->requiredFingers().' required fingers before saving.',
                    ]);
                }
                $this->recapture->fingerSaved($farmer, $permit);
            }

            return $prints;
        });

        return response()->json([
            'data' => FarmerFingerprintResource::collection($prints)->resolve(),
            'meta' => $this->biometrics->status($farmer->fresh()),
        ], 201);
    }

    /**
     * Forget one finger. For a capture taken from the wrong person — a wrong
     * template is worse than none, because it refuses the real beneficiary at
     * the counter and tells nobody why.
     */
    public function destroy(Farmer $farmer, string $finger): JsonResponse
    {
        $position = FingerPosition::tryFrom(strtoupper($finger));

        if ($position === null) {
            return response()->json(['message' => 'There is no finger called "'.$finger.'".'], 422);
        }

        $removed = $this->biometrics->forget($farmer, $position, request()->user());

        return response()->json([
            'data' => ['removed' => $removed],
            'meta' => $this->biometrics->status($farmer->fresh()),
        ], $removed ? 200 : 404);
    }

    /**
     * The fingers enrolment asks for, in order, with their labels. Served so
     * the handset and the console do not each hard-code their own list and
     * drift apart from the enum.
     */
    public function fingers(): AnonymousResourceCollection|JsonResponse
    {
        return response()->json([
            'data' => collect(FingerPosition::cases())->map(fn (FingerPosition $f): array => [
                'value' => $f->value,
                'label' => $f->label(),
                'code' => $f->code(),
                'preferred_order' => array_search($f, FingerPosition::preferredOrder(), true) === false
                    ? null
                    : array_search($f, FingerPosition::preferredOrder(), true) + 1,
            ])->all(),
        ]);
    }
}
