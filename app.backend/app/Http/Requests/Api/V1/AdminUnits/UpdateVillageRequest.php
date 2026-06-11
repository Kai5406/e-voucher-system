<?php

namespace App\Http\Requests\Api\V1\AdminUnits;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVillageRequest extends FormRequest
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
        $id = $this->route('village')?->id;

        return [
            'gvh_id' => ['required', 'uuid', 'exists:group_village_heads,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('villages', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:120'],
            'section_ids' => ['nullable', 'array'],
            'section_ids.*' => ['uuid', 'exists:sections,id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
        if ($this->filled('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }
}
