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
        // Only when it was actually sent. Merging a null would turn "I did not
        // claim by national ID" into "I claimed an empty one", which the
        // required_without rule then reads as a claim.
        if ($this->filled('national_id')) {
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
            // Exactly one of the two, and never both — an ambiguous claim is
            // worse than no claim.
            'national_id' => ['required_without:farmer_id', 'prohibits:farmer_id', 'string', new NationalId],

            /*
             * The same 1:1 claim, made by id instead.
             *
             * For a counter that already knows who it is serving: the voucher
             * names its beneficiary, so the person collecting is claiming to
             * be somebody the server already identified a moment ago. Asking
             * the dealer to also type a national ID would add a step without
             * adding proof, and putting national IDs into the redemption
             * payload so the browser could quote them back would spread them
             * across every lookup for no gain.
             *
             * This is still one person, named exactly. It is not a search, and
             * the ticket it issues is still bound to that one beneficiary.
             */
            'farmer_id' => ['required_without:national_id', 'uuid'],

            // Optional, and when it is given only that finger is served. A
            // counter checking a right thumb has no business receiving the
            // other nine.
            'finger' => ['nullable', Rule::enum(FingerPosition::class)],
        ];
    }

    /** The beneficiary id, when the claim was made that way. */
    public function farmerId(): ?string
    {
        return $this->filled('farmer_id') ? (string) $this->input('farmer_id') : null;
    }

    public function finger(): ?FingerPosition
    {
        return $this->filled('finger')
            ? FingerPosition::tryFrom((string) $this->input('finger'))
            : null;
    }
}
