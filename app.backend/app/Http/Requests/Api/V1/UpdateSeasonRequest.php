<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Season;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeasonRequest extends FormRequest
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
        /** @var Season $season */
        $season = $this->route('season');

        return [
            'name' => [
                'required',
                'string',
                'max:64',
                Rule::unique('seasons', 'name')->ignore($season->getKey()),
            ],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
