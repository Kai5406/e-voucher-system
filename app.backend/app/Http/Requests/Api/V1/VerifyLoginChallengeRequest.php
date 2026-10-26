<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VerifyLoginChallengeRequest extends FormRequest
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
            'challenge_id' => ['required', 'uuid'],
            // Six digits, or a recovery code.
            //
            // The shape is still pinned — accepting anything at all invites a
            // slower comparison per guess — but it can no longer be `digits:6`.
            // Somebody who has lost the phone holding their authenticator app
            // types a recovery code into this same field, and a rule that only
            // allowed six digits refused it before it ever reached the
            // verifier. That is the one moment the recovery code exists for.
            'code' => ['required', 'string', 'regex:/^(\d{6}|[A-Za-z0-9]{5}-[A-Za-z0-9]{5})$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Enter the 6-digit code, or one of your recovery codes.',
        ];
    }

    /**
     * People paste the code with the space the app shows it with.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => trim(preg_replace('/\s+/', '', (string) $this->input('code')) ?? ''),
            ]);
        }
    }
}
