<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Removing a second factor, or replacing the way around it.
 *
 * Both take the password. An attacker sitting on a borrowed session turning
 * off the second factor is exactly what the second factor exists to prevent,
 * and new recovery codes are a fresh set of keys past it.
 */
class DisableTotpRequest extends FormRequest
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
            'password' => ['required', 'string'],
        ];
    }
}
