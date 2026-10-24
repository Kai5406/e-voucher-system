<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Services\BiometricService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for one fingerprint capture.
 *
 * Note what quality is *not*: a gate. It is recorded and nothing here refuses
 * a weak capture, because a worn fingertip is a fact about farming by hand and
 * not a reason to send somebody away. The follow-up list is built from it
 * instead; see {@see BiometricService}.
 *
 * The template's own shape is checked in the service rather than here, because
 * the same rule has to hold for a capture arriving through any path, not only
 * through this form.
 */
class StoreFingerprintRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:farmers.enrol_biometrics` route
     * middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('finger')) {
            $this->merge(['finger' => strtoupper((string) $this->input('finger'))]);
        }

        if ($this->has('template_format')) {
            $this->merge(['template_format' => strtoupper((string) $this->input('template_format'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'finger' => ['required', Rule::enum(FingerPosition::class)],

            // Never defaulted. A template read as the wrong format does not
            // error, it silently fails to match — and at a counter that looks
            // exactly like the wrong person standing there.
            'template_format' => ['required', Rule::enum(TemplateFormat::class)],

            'template' => ['required', 'string'],

            'quality' => ['nullable', 'integer', 'min:0', 'max:100'],

            // Which unit took the capture. When a scanner turns out to be
            // faulty, this is the only way to find the enrolments it produced.
            'device_model' => ['nullable', 'string', 'max:40'],
            'device_serial' => ['nullable', 'string', 'max:64'],

            // When the finger was actually read, which on an offline handset
            // is days before the server hears about it. `before_or_equal:now`
            // because a capture from the future is a wrong device clock, and
            // that matters: it is what the audit trail will be read against.
            'captured_at' => ['nullable', 'date', 'before_or_equal:now'],

            // Offline replay key, as everywhere else in the capture path.
            'client_reference' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'captured_at.before_or_equal' => 'That capture is dated in the future. Check the clock on the scanning device.',
        ];
    }
}
