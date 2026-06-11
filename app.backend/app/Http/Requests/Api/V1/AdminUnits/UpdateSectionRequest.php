<?php

namespace App\Http\Requests\Api\V1\AdminUnits;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSectionRequest extends FormRequest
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
        $id = $this->route('section')?->id;

        return [
            'epa_id' => ['required', 'uuid', 'exists:extension_planning_areas,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('sections', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:120'],
            'village_ids' => ['nullable', 'array'],
            'village_ids.*' => ['uuid', 'exists:villages,id'],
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
