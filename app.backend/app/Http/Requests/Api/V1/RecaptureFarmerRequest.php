<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\PhoneOwnership;
use App\Enums\SmsLanguage;
use App\Models\Farmer;
use App\Rules\NationalId;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Redoing a verified farmer's details under a recapture permit.
 *
 * The same fields as verifying them, each optional: a field left out is left
 * as it is. The National ID may change (a mistyped card) but not to one
 * another farmer already holds.
 */
class RecaptureFarmerRequest extends FormRequest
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
        /** @var Farmer $farmer */
        $farmer = $this->route('farmer');

        return [
            'recapture_permit_id' => ['required', 'uuid'],
            'device' => ['nullable', 'string', 'max:120'],
            'roster_entry_id' => ['nullable', 'uuid', 'exists:beneficiary_roster,id'],

            'group_id' => ['sometimes', 'uuid', Rule::exists('groups', 'id')],
            'ta_id' => ['nullable', 'uuid', 'exists:traditional_authorities,id'],
            'gvh_id' => ['nullable', 'uuid', 'exists:group_village_heads,id'],
            'village_id' => ['nullable', 'uuid', 'exists:villages,id'],
            'section_id' => ['nullable', 'uuid', 'exists:sections,id'],
            'full_name' => ['sometimes', 'string', 'max:255'],
            'national_id' => [
                'sometimes',
                'string',
                new NationalId,
                Rule::unique('farmers', 'national_id')->ignore($farmer->getKey()),
            ],
            'phone' => ['sometimes', 'string', 'max:32', new PhoneNumber],
            'phone_belongs_to' => ['nullable', Rule::enum(PhoneOwnership::class)],
            'phone_owner_name' => ['nullable', 'string', 'max:120'],
            'language' => ['nullable', 'string', Rule::enum(SmsLanguage::class)],
            'gender' => ['sometimes', 'string', 'in:M,F'],
            'age' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'household_size' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'farm_size_ha' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'disability_status' => ['nullable', 'string', 'in:NONE,PHYSICAL,VISUAL,HEARING'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('national_id')) {
            $this->merge(['national_id' => NationalId::normalise((string) $this->input('national_id'))]);
        }
    }
}
