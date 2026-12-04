<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AgroDealer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgroDealerRequest extends FormRequest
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
        /** @var AgroDealer $dealer */
        $dealer = $this->route('agroDealer');
        $excludeId = $dealer->getKey();

        return [
            'shop_name' => ['required', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:255'],
            'district_id' => ['required', 'string', 'exists:districts,id'],
            'epa_id' => ['required', 'string', 'exists:extension_planning_areas,id'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'device_type' => ['required', 'string', 'in:SMARTPHONE,USSD'],
            'accreditation_status' => ['nullable', 'string', 'in:PENDING,ACCREDITED,REVOKED'],
            // The agro-dealers (companies) this point sells for.
            'supplier_ids' => ['sometimes', 'array'],
            'supplier_ids.*' => ['uuid', Rule::exists('suppliers', 'id')],
            'user_id' => [
                'nullable',
                'uuid',
                Rule::exists('users', 'id'),
                Rule::unique('agro_dealers', 'user_id')->ignore($excludeId),
            ],
        ];
    }
}
