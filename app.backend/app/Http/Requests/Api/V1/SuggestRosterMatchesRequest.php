<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ask which lines of PMU's list might be the person in front of you.
 *
 * Everything is optional except the need for at least one of name and
 * national ID — the ID card gives both, but a scanner that failed leaves the
 * enumerator typing a name, and that must still work.
 *
 * `national_id` is NOT validated against App\Rules\NationalId here. A card
 * that scans to something odd is exactly the case worth searching on, and
 * refusing the request would leave the enumerator with no way forward.
 */
class SuggestRosterMatchesRequest extends FormRequest
{
    /**
     * Authorization is handled by the `permission:roster.view` route middleware.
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
            'name' => ['nullable', 'string', 'max:180', 'required_without:national_id'],
            'national_id' => ['nullable', 'string', 'max:60', 'required_without:name'],
            'fo_code' => ['nullable', 'string', 'max:40'],
            'gender' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required_without' => 'Give a name or a national ID to search on.',
            'national_id.required_without' => 'Give a name or a national ID to search on.',
        ];
    }
}
