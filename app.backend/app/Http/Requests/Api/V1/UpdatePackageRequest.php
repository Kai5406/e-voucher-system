<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePackageRequest extends FormRequest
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
            'season_id' => ['required', 'uuid', Rule::exists('seasons', 'id')],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', 'in:FERTILIZER,SEEDS,COMBO'],
            'is_active' => ['nullable', 'boolean'],
            // Off means the whole package is collected in one visit; on lets a
            // farmer take one input now and the rest later.
            'allows_partial_redemption' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.input_name' => ['required', 'string', 'max:120'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'items.*.order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
