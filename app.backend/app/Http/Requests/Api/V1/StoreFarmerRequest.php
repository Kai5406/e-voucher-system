<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Farmer;
use App\Models\Group;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFarmerRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:farmers.update` route middleware.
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
            'group_id' => [
                'required',
                'uuid',
                Rule::exists('groups', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $group = Group::find($value);
                    if (! $group) {
                        return;
                    }
                    $count = Farmer::where('group_id', $value)->count();
                    if ($count >= $group->max_members) {
                        $fail("This group is full ({$group->max_members} members max).");
                    }
                },
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'national_id' => ['required', 'string', 'max:64', Rule::unique('farmers', 'national_id')],
            'phone' => ['required', 'string', 'max:32'],
            'gender' => ['required', 'string', 'in:M,F'],
            'age' => ['required', 'integer', 'min:0', 'max:120'],
            'household_size' => ['required', 'integer', 'min:1', 'max:50'],
            'farm_size_ha' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'disability_status' => ['nullable', 'string', 'in:NONE,MILD,MODERATE,SEVERE'],
            'thumb_ref' => ['nullable', 'string', 'max:128'],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'validation_status' => ['nullable', 'string', 'in:PENDING,VALIDATED,REJECTED,DEREGISTERED'],
            'validation_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
