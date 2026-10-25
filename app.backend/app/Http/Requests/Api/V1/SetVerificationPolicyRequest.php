<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\VerificationPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Change how much proof the counter must have.
 *
 * A short form with one real field, and a reason, because this is a programme
 * decision that changes what happens to a person standing at a counter. Six
 * months later somebody will ask who tightened it, when, and what they were
 * looking at — and the answer has to be somewhere other than a memory.
 */
class SetVerificationPolicyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('policy')) {
            $this->merge(['policy' => strtoupper((string) $this->input('policy'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'policy' => ['required', Rule::enum(VerificationPolicy::class)],

            // Required, unlike most notes in this system. Tightening to
            // fingerprint-only sends every unenrolled beneficiary down the
            // override path, and loosening it accepts a card where a finger
            // was demanded. Either way somebody weighed something, and the
            // weighing is the part worth keeping.
            'note' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Say in a sentence why the policy is changing. It is kept with the change.',
            'note.min' => 'Say in a sentence why the policy is changing. It is kept with the change.',
        ];
    }

    public function policy(): VerificationPolicy
    {
        return VerificationPolicy::from((string) $this->validated('policy'));
    }
}
