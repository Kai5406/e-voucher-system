<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\FingerPosition;
use App\Rules\NationalId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A claim: "the person in front of me holds this national ID."
 *
 * One ID, exactly. No name search, no partial, no list — see
 * [\App\Services\IdentityVerificationService] for why a 1:1 claim is the whole
 * point and a search would undo it.
 */
class VerifyIdentityRequest extends FormRequest
{
    /**
     * Normalise before validating, so a card scanned in lower case or with
     * spaces is the same claim as one typed in upper case. The rule and the
     * lookup then see one shape.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('national_id')) {
            $this->merge(['national_id' => NationalId::normalise($this->input('national_id'))]);
        }

        if ($this->filled('finger')) {
            $this->merge(['finger' => strtoupper((string) $this->input('finger'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'national_id' => ['required', 'string', new NationalId],

            // Optional, and when it is given only that finger is served. A
            // counter checking a right thumb has no business receiving the
            // other nine.
            'finger' => ['nullable', Rule::enum(FingerPosition::class)],
        ];
    }

    public function finger(): ?FingerPosition
    {
        return $this->filled('finger')
            ? FingerPosition::tryFrom((string) $this->input('finger'))
            : null;
    }
}
