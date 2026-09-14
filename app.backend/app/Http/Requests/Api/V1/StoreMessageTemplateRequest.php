<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\SmsLanguage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Start a translation of a trigger in one more language.
 */
class StoreMessageTemplateRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:64'],
            'language' => ['required', 'string', Rule::enum(SmsLanguage::class)],
        ];
    }
}
