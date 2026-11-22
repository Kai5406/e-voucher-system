<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Several fingers saved together, all or none.
 *
 * The console's capture panel holds every finger it reads until the officer
 * clicks Save. Saving them one at a time meant a recapture permit wiped the
 * old set on the FIRST finger, and one bad read after that left a beneficiary
 * with half a set and no way back but deleting them. One request, one
 * transaction: either the new set is on file, or nothing changed.
 *
 * The identity checks are the single-finger request's, unchanged: one check
 * covers the whole set, because it is one person at the desk.
 */
class StoreFingerprintSetRequest extends StoreFingerprintRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $fingers = $this->input('fingers');
        if (is_array($fingers)) {
            $this->merge(['fingers' => array_map(function ($row) {
                if (! is_array($row)) {
                    return $row;
                }
                foreach (['finger', 'template_format'] as $field) {
                    if (isset($row[$field])) {
                        $row[$field] = strtoupper((string) $row[$field]);
                    }
                }

                return $row;
            }, $fingers)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $shared = collect(parent::rules())
            ->except(['finger', 'template_format', 'template', 'quality', 'device_model', 'device_serial', 'client_reference'])
            ->all();

        return [
            ...$shared,
            'fingers' => ['required', 'array', 'min:1', 'max:'.count(FingerPosition::cases())],
            'fingers.*.finger' => ['required', 'distinct', Rule::enum(FingerPosition::class)],
            'fingers.*.template_format' => ['required', Rule::enum(TemplateFormat::class)],
            'fingers.*.template' => ['required', 'string'],
            'fingers.*.quality' => ['nullable', 'integer', 'min:0', 'max:100'],
            'fingers.*.device_model' => ['nullable', 'string', 'max:40'],
            'fingers.*.device_serial' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'fingers.required' => 'Take at least one finger before saving.',
            'fingers.*.finger.distinct' => 'The same finger appears twice in this set.',
        ];
    }
}
