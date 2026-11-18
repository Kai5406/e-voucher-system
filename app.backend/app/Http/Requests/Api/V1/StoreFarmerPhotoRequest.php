<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One photograph of one beneficiary.
 *
 * The rules are tighter than an ordinary image upload, because the handset
 * already cropped the picture to a passport shape before sending it. Anything
 * arriving outside that shape is not a portrait from our own app — it is a
 * gallery photograph, a screenshot, or a bug — and the right place to find
 * that out is here, not in a reviewer's face six months later.
 */
class StoreFarmerPhotoRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:farmers.enrol_biometrics` route
     * middleware — the same grant as capturing a fingerprint, because taking
     * the photograph is part of the same act of enrolment.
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
            'photo' => [
                'required',
                'file',
                // JPEG only. The app encodes JPEG, and accepting PNG as well
                // would mean a 900 KB portrait where a 40 KB one would do, on
                // a connection that is being paid for by the megabyte.
                'mimetypes:image/jpeg',
                // 512 KB. A 240x320 JPEG is tens of kilobytes; anything near
                // this ceiling means the crop did not happen.
                'max:512',
                'dimensions:min_width=180,min_height=240,max_width=1200,max_height=1600',
            ],
            // When the shutter fired on the handset, which on an offline phone
            // is days before the server hears about it.
            //
            // A time in the future is NOT refused. It means the phone's clock
            // runs fast, and refusing made the handset drop the portrait for
            // good — two beneficiaries lost theirs that way on 2026-11-14.
            // FarmerPhotoService clamps it to the server's clock instead.
            'captured_at' => ['nullable', 'date'],
            // A recapture the office allowed; recorded as a revision.
            'recapture_permit_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.mimetypes' => 'The photograph has to be a JPEG, as the app takes it.',
            'photo.max' => 'That photograph is too large to be the cropped portrait the app produces.',
            'photo.dimensions' => 'That is not a passport-shaped portrait. It looks like a full picture rather than a crop.',
        ];
    }
}
