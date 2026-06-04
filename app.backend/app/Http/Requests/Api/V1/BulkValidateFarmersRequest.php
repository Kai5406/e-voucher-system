<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkValidateFarmersRequest extends FormRequest
{
    /**
     * Authorization is handled by the `permission:farmers.validate` route middleware.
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
            'farmer_ids' => ['required', 'array', 'min:1', 'max:500'],
            'farmer_ids.*' => ['uuid', Rule::exists('farmers', 'id')],
            'status' => ['required', Rule::in(['VALIDATED', 'REJECTED', 'DEREGISTERED', 'PENDING'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
