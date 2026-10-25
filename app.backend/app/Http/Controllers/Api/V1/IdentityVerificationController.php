<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerifyIdentityRequest;
use App\Models\FarmerFingerprint;
use App\Rules\PhoneNumber;
use App\Services\IdentityVerificationService;
use Illuminate\Http\JsonResponse;

/**
 * The one endpoint in this system that hands a fingerprint template back out.
 *
 * It serves a single claimed beneficiary — see
 * [\App\Services\IdentityVerificationService] for why 1:1 and not a search —
 * and every call is audited whatever the outcome.
 *
 * The comparison itself happens on the device, because the matcher is part of
 * the scanner's SDK and because a redemption counter in rural Malawi cannot
 * depend on a signal for the thing it does all day. The server's job is to
 * answer "here is the template for the person you say this is".
 */
class IdentityVerificationController extends Controller
{
    public function __construct(private readonly IdentityVerificationService $verification) {}

    /**
     * Fetch the template(s) for one claimed national ID.
     *
     * 404 for an unknown or malformed ID, and the message deliberately does
     * not distinguish them. "No beneficiary holds that ID" and "that is not a
     * valid ID" are the same answer to somebody working through guesses, and
     * the difference is in the audit log where it belongs.
     */
    public function show(VerifyIdentityRequest $request): JsonResponse
    {
        // Two ways to name one person, never a way to name several. A
        // redemption counter already knows who the voucher is for, so it says
        // so by id; a counter working from a card says so by the number on it.
        $result = $request->farmerId() !== null
            ? $this->verification->forKnownBeneficiary(
                $request->farmerId(),
                $request->finger(),
                $request->user(),
            )
            : $this->verification->forClaimedIdentity(
                (string) $request->validated('national_id'),
                $request->finger(),
                $request->user(),
            );

        if ($result === null) {
            return response()->json([
                'message' => 'No beneficiary was found for that National ID.',
            ], 404);
        }

        $farmer = $result['farmer'];
        $fingerprints = $result['fingerprints'];
        $ticket = $result['ticket'];

        return response()->json([
            'data' => [
                // Enough to show the officer who they are about to serve, and
                // no more. No roster binding, no validation history, no
                // entitlement — this endpoint answers one question.
                'beneficiary' => [
                    'id' => $farmer->getKey(),
                    'farmer_code' => $farmer->farmer_code,
                    'full_name' => $farmer->full_name,
                    'national_id' => $farmer->national_id,
                    'gender' => $farmer->gender,
                    'age' => $farmer->age,
                    'phone' => PhoneNumber::forHumans($farmer->phone),
                    'group' => $farmer->group?->name,
                    'group_code' => $farmer->group?->group_code,
                    'village' => $farmer->village?->name,
                ],
                'fingerprints' => $fingerprints->map(fn (FarmerFingerprint $print): array => [
                    'finger' => $print->finger->value,
                    'finger_label' => $print->finger->label(),
                    'template_format' => $print->template_format->value,
                    // The reason this endpoint exists. Nothing else in the API
                    // returns this field.
                    'template' => $print->template,
                    'quality' => $print->quality,
                    'captured_at' => $print->captured_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'meta' => [
                'fingerprints_served' => $fingerprints->count(),
                // Quote this back when redeeming after a successful match. It
                // is what turns "the device says the finger matched" into a
                // claim anchored to a real, timed, attributable server event —
                // see App\Models\VerificationTicket for what that does and
                // does not establish.
                //
                // Null when nobody is enrolled: there was no template to match
                // against, so there is nothing to vouch for.
                'verification_ticket' => $ticket?->getKey(),
                'verification_ticket_expires_at' => $ticket?->expires_at?->toIso8601String(),
                // So a handset can tell "this person enrolled no fingers" from
                // "the finger you asked for is not one of them". The first
                // means fall back to another check; the second means ask for a
                // different finger.
                'enrolled_fingers' => $farmer->fingerprints()
                    ->orderBy('finger')
                    ->pluck('finger')
                    ->all(),
            ],
        ]);
    }
}
