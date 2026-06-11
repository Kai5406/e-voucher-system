<?php

namespace App\Http\Requests\Api\V1\AdminUnits;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDistrictRequest extends FormRequest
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
        $id = $this->route('district')?->id;

        return [
            'region_id' => ['required', 'uuid', 'exists:regions,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('districts', 'code')->ignore($id)],
            'vote_code' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'vote_code'] as $key) {
            if ($this->filled($key)) {
                $this->merge([$key => strtoupper(trim((string) $this->input($key)))]);
            }
        }
        if ($this->filled('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }
}
