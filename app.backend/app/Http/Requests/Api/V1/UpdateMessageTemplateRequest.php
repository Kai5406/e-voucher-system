<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMessageTemplateRequest extends FormRequest
{
    /**
     * Authorization is handled by the `permission:notifications.templates` route middleware.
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
            // The 918-character ceiling is six GSM-7 segments. Not a technical
            // limit — a deterrent. Anything longer is either a mistake or a
            // wording problem, and at national volume it is a very expensive one.
            'body' => ['required', 'string', 'min:10', 'max:918'],
            // Email only. Rendered with the same variables as the body, so it
            // gets the same unknown-placeholder guard in the service.
            'subject' => ['nullable', 'string', 'max:191'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.max' => 'A message this long costs six SMS segments per recipient. Shorten it.',
        ];
    }
}
