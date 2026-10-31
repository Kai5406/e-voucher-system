<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Take a roster line out of the "still to find" pile without binding anybody
 * to it. The reason is not optional: this is the one action that makes a
 * listed beneficiary disappear from the worklist.
 */
class DiscardRosterEntryRequest extends FormRequest
{
    /**
     * Authorization is handled by the `permission:roster.match` route middleware.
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
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'A reason is required to exclude this record.',
            'reason.min' => 'Provide a specific reason. It is retained in the audit trail.',
        ];
    }
}
