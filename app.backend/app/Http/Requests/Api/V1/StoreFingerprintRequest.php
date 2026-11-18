<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\Farmer;
use App\Rules\NationalId;
use App\Services\BiometricService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

        foreach (['captured_via', 'identity_check'] as $field) {
            if ($this->filled($field)) {
                $this->merge([$field => strtoupper((string) $this->input($field))]);
            }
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
            // is days before the server hears about it.
            //
            // A time in the future is NOT refused. It means the device's
            // clock runs fast, and refusing it stopped a desk PC from saving
            // any finger at all on 2026-11-15, in front of the beneficiary.
            // BiometricService caps it at the server's clock instead, so the
            // audit trail never carries a future time either.
            'captured_at' => ['nullable', 'date'],

            // Offline replay key, as everywhere else in the capture path.
            'client_reference' => ['nullable', 'string', 'max:64'],

            // A recapture the office allowed: the old set is cleared once and
            // replaced, even for somebody who may not recapture on their own.
            'recapture_permit_id' => ['nullable', 'uuid'],

            // The fingerprint desk. A finger taken at a PC, minutes after the
            // handset saw the beneficiary and by a different officer, has to
            // say how that officer knew it was the same person. Without this
            // the desk is where somebody's cousin enrols in their place.
            'captured_via' => ['nullable', 'string', 'in:'.implode(',', self::CAPTURED_VIA)],
            'identity_check' => [
                'nullable',
                'required_if:captured_via,DESK',
                'string',
                'in:'.implode(',', self::IDENTITY_CHECKS),
            ],
            'confirm_national_id' => ['nullable', 'required_if:identity_check,NATIONAL_ID', 'string', 'max:32'],
        ];
    }

    // REMOTE_PC: taken at a paired PC through "Send to PC" and pushed by the
    // handset. The face check happened at the PC and is audited there
    // (remote_capture.completed), so no identity_check is asked for again.
    public const CAPTURED_VIA = ['HANDSET', 'DESK', 'REMOTE_PC'];

    public const IDENTITY_CHECKS = ['PHOTO', 'NATIONAL_ID'];

    /**
     * The two identity checks, held to what they claim.
     *
     * PHOTO is refused for a beneficiary with no portrait on file: there is
     * nothing to compare a face against, and a ticked box with nothing behind
     * it is worse than no box. NATIONAL_ID must be the number on file, typed
     * from the card in the person's hand.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $farmer = $this->route('farmer');
            if (! $farmer instanceof Farmer) {
                return;
            }

            $check = $this->input('identity_check');

            if ($check === 'PHOTO' && blank($farmer->photo_path)) {
                $validator->errors()->add(
                    'identity_check',
                    'No photograph is on file for this beneficiary. Enter the National ID from the card instead.',
                );
            }

            if ($check === 'NATIONAL_ID'
                // Spaces and hyphens forgiven: the card prints the number in
                // groups, and a desk officer types what they see.
                && NationalId::normalise(preg_replace('/[\s-]+/', '', (string) $this->input('confirm_national_id'))) !== $farmer->national_id) {
                $validator->errors()->add(
                    'confirm_national_id',
                    'The National ID entered does not match the record. Check the card. A mismatch may indicate a different person.',
                );
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identity_check.required_if' => 'Identity confirmation is required: compare the face with the photograph, or enter the National ID from the card.',
            'confirm_national_id.required_if' => 'Enter the National ID from the card.',
        ];
    }
}
