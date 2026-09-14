<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\SmsLanguage;
use App\Models\Farmer;
use App\Models\Group;
use App\Rules\NationalId;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFarmerRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:farmers.update` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Upper-case the national ID before validation so the unique check and
     * the stored value see the same string as the create path does.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('national_id')) {
            $this->merge(['national_id' => NationalId::normalise($this->input('national_id'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Farmer $farmer */
        $farmer = $this->route('farmer');
        $excludeId = $farmer->getKey();

        return [
            'group_id' => [
                'required',
                'uuid',
                Rule::exists('groups', 'id'),
                function (string $attribute, mixed $value, \Closure $fail) use ($excludeId): void {
                    $group = Group::find($value);
                    if (! $group) {
                        return;
                    }
                    $count = Farmer::where('group_id', $value)
                        ->where('id', '!=', $excludeId)
                        ->count();
                    if ($count >= $group->max_members) {
                        $fail("This group is full ({$group->max_members} members max).");
                    }
                },
            ],
            // Farmer-level location chain — all nullable; UI flags gaps.
            'ta_id' => ['nullable', 'uuid', 'exists:traditional_authorities,id'],
            'gvh_id' => ['nullable', 'uuid', 'exists:group_village_heads,id'],
            'village_id' => ['nullable', 'uuid', 'exists:villages,id'],
            'section_id' => ['nullable', 'uuid', 'exists:sections,id'],

            'full_name' => ['required', 'string', 'max:255'],
            'national_id' => [
                'required',
                'string',
                new NationalId,
                Rule::unique('farmers', 'national_id')->ignore($excludeId),
            ],
            'phone' => ['required', 'string', 'max:32'],
            // Empty means "as the group" — the common case.
            'language' => ['nullable', 'string', Rule::enum(SmsLanguage::class)],
            'gender' => ['required', 'string', 'in:M,F'],
            'age' => ['required', 'integer', 'min:0', 'max:120'],
            'household_size' => ['required', 'integer', 'min:1', 'max:50'],
            'farm_size_ha' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'disability_status' => ['nullable', 'string', 'in:NONE,PHYSICAL,VISUAL,HEARING'],
            'thumb_ref' => ['nullable', 'string', 'max:128'],
            'biometric_ref' => ['nullable', 'string', 'max:128'],
            'office_role' => [
                'nullable',
                'string',
                'in:CHAIRPERSON,SECRETARY,TREASURER',
                function (string $attribute, mixed $value, \Closure $fail) use ($excludeId): void {
                    if (! $value) {
                        return;
                    }
                    $groupId = $this->input('group_id');
                    if (! $groupId) {
                        return;
                    }
                    $exists = Farmer::where('group_id', $groupId)
                        ->where('office_role', $value)
                        ->where('id', '!=', $excludeId)
                        ->exists();
                    if ($exists) {
                        $fail("This group already has a {$value}.");
                    }
                },
            ],
            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'validation_status' => ['nullable', 'string', 'in:PENDING,VALIDATED,REJECTED,DEREGISTERED'],
            'validation_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
