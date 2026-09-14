<?php

namespace App\Http\Requests\Api\V1;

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

            // The dealer app's idempotency key; same contract as offline captures.
            'client_reference' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9:._-]+$/'],

            'channel' => ['nullable', 'string', 'in:WEB,USSD,APP'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
