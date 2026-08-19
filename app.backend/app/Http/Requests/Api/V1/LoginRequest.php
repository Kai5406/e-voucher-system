<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            // Sent only by the mobile app, which generates and stores its own
            // UUID on first run. Its presence is also what tells us this is an
            // app login rather than a browser one, which decides whether the
            // one-time code goes by SMS or by email.
            'device_id' => ['nullable', 'string', 'max:64'],
        ];
    }
}
