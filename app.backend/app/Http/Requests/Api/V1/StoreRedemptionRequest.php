<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\FingerPosition;
use App\Enums\VerificationMethod;
use App\Models\Redemption;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRedemptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Upper-case the verification fields before validating, so a handset that
     * sends `fingerprint` makes the same claim as one that sends
     * `FINGERPRINT`. The enum rules then see one shape, exactly as
     * [VerifyIdentityRequest] does for the national ID.
     */
    protected function prepareForValidation(): void
    {
        foreach (['verification_method', 'verification_finger'] as $field) {
            if ($this->filled($field)) {
                $this->merge([$field => strtoupper((string) $this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'voucher_id' => ['required', 'uuid', Rule::exists('vouchers', 'id')],
            'agro_dealer_id' => ['nullable', 'uuid', Rule::exists('agro_dealers', 'id')],

            // Which package items are being handed over on this visit. Omitted
            // means everything still outstanding. Whether a subset is allowed
            // at all is the package's decision, checked in the service against
            // the locked voucher — not here, where nothing is locked yet.
            'items' => ['nullable', 'array'],
            'items.*' => ['uuid', Rule::exists('package_items', 'id')],

            'collected_by' => ['nullable', 'string', Rule::in(Redemption::COLLECTED_BY)],
            'collected_by_farmer_id' => [
                'nullable',
                'uuid',
                Rule::exists('farmers', 'id'),
                Rule::requiredIf(fn (): bool => $this->input('collected_by') === Redemption::COLLECTED_BY_GROUP_LEADER),
            ],

            // How the person collecting was proved to be who they claimed.
            //
            // Required, with no default. A redemption request that does not
            // say how it checked is refused, because the voucher code stopped
            // being a password the day sequential numbers became possible. The
            // service checks this again — see RedemptionVerificationService —
            // and that copy is the one that matters, since the service can be
            // called from a command or a test that never passed through here.
            'verification_method' => ['required', Rule::enum(VerificationMethod::class)],

            // The member's secret PIN, typed by the member. Checked whenever
            // it is sent; required only when the programme says so.
            'pin' => ['nullable', 'string', 'regex:/^\d{6}$/'],

            // The ticket from `POST verify/identity` that backs a fingerprint
            // claim. Only meaningful with FINGERPRINT, and the service decides
            // whether its absence is an offline match or a missing check — the
            // rules for that live with the policy, not here.
            'verification_ticket_id' => ['nullable', 'uuid'],

            // A fingerprint match the handset made against a template it
            // already held, with no network. Recorded as weaker evidence than
            // a match the server can corroborate.
            'verification_offline' => ['nullable', 'boolean'],

            // The matcher's own score and the finger used, as the device
            // reported them. Diagnostic: nothing on the server compares the
            // score to a threshold, because the threshold lives in the SDK on
            // the handset where the comparison happened.
            'verification_score' => ['nullable', 'integer', 'between:0,65535'],
            'verification_finger' => ['nullable', Rule::enum(FingerPosition::class)],

            // Required for an override, where it is the whole point of the
            // record. The length floor is in the service with the rest of the
            // rule, so a caller that bypasses this class still meets it.
            'verification_note' => ['nullable', 'string', 'max:500'],

            // A shared voucher number: the pass that says both members were
            // checked together at this counter (PairPassService).
            'pair_pass_id' => ['nullable', 'uuid'],

            // The dealer app's idempotency key; same contract as offline captures.
            'client_reference' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9:._-]+$/'],

            'channel' => ['nullable', 'string', 'in:WEB,USSD,APP'],
            // Where the hand-over happened. The same rule as registration:
            // required of a counter handset, optional from the console. A
            // redemption and the registration it pays out against should both
            // be placeable on a map, or neither is worth plotting.
            'gps_lat' => ['required_with:client_reference', 'nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['required_with:client_reference', 'nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'gps_lat.required_with' => 'This hand-over carries no GPS point. Record the location on the handset and send it again.',
            'gps_lng.required_with' => 'This hand-over carries no GPS point. Record the location on the handset and send it again.',
        ];
    }
}
