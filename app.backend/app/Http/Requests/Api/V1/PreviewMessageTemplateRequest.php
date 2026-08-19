<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewMessageTemplateRequest extends FormRequest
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
            'code' => ['required', 'string', Rule::in(app(SmsTriggerCatalog::class)->codes())],
            // No length rule here: the whole point of the preview is to show an
            // author that their draft is too long before they try to save it.
            'body' => ['required', 'string'],
        ];
    }
}
