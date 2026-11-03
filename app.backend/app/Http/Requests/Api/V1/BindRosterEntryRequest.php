<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\RosterMatchMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Bind one enrolled farmer to one line of PMU's list.
 *
 * The note is required for a MANUAL match. That is enforced in
 * RosterMatchService as well, not only here, because the rule is about the
 * decision rather than about the HTTP request — the console, the app and an
 * artisan command all have to obey it.
 */
class BindRosterEntryRequest extends FormRequest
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
            'roster_entry_id' => ['required', 'uuid', 'exists:beneficiary_roster,id'],
            'farmer_id' => ['required', 'uuid', 'exists:farmers,id'],
            'match_method' => ['required', 'string', Rule::enum(RosterMatchMethod::class)],
            'match_note' => ['nullable', 'string', 'max:1000', 'required_if:match_method,MANUAL,OFFICE'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'match_note.required_if' => 'A justification is required for a manual match. State why this record refers to the same person.',
        ];
    }
}
