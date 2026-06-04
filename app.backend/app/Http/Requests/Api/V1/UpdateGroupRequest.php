<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGroupRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:groups.update` route middleware.
     */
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
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:CLUB,COOP'],
            'district' => ['required', 'string', 'max:120'],
            'epa' => ['required', 'string', 'max:120'],
            'section' => ['nullable', 'string', 'max:120'],
            'leader_name' => ['required', 'string', 'max:255'],
            'leader_national_id' => ['required', 'string', 'max:64'],
            'leader_phone' => ['required', 'string', 'max:32'],
            'leader_thumb_ref' => ['nullable', 'string', 'max:128'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['nullable', 'string', 'in:ACTIVE,SUSPENDED'],
            'max_members' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
