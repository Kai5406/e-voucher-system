<?php

namespace App\Http\Resources;

use App\Models\FarmerFingerprint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A fingerprint, described but not disclosed.
 *
 * There is no `template` key below and there must never be one. Everything
 * here answers "is this finger on file, is the capture any good, who took it
 * and when" — which is all a console screen or an officer needs. The bytes
 * themselves are biometric data belonging to a beneficiary who cannot change
 * them if they leak, so they leave the database only through a deliberate,
 * separately permissioned path.
 *
 * `template_bytes` is the size, not the content. It is here because "something
 * is stored" is a question the console has to be able to answer without the
 * stored thing crossing the wire.
 *
 * @mixin FarmerFingerprint
 */
class FarmerFingerprintResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'farmer_id' => $this->farmer_id,
            'finger' => $this->finger->value,
            'finger_label' => $this->finger->label(),
            'finger_code' => $this->finger->code(),
            'template_format' => $this->template_format->value,
            'template_format_label' => $this->template_format->label(),
            // Worth surfacing: an enrolment stored only in a vendor's own
            // format ties the programme to that vendor for the life of the
            // data, and somebody should be able to see that on a screen.
            'vendor_neutral' => $this->template_format->isVendorNeutral(),
            'template_bytes' => $this->templateBytes(),
            'quality' => $this->quality,
            'strong' => $this->isStrong(),
            'device_model' => $this->device_model,
            'device_serial' => $this->device_serial,
            'captured_at' => $this->captured_at?->toIso8601String(),
            // Where it was taken (handset, desk, remote PC) and how the desk
            // knew it was the right person: what a reviewer asks first.
            'captured_via' => $this->captured_via,
            'identity_check' => $this->identity_check,
            'captured_by' => $this->whenLoaded('capturedBy', fn () => [
                'id' => $this->capturedBy?->id,
                'name' => $this->capturedBy?->name,
            ]),
        ];
    }
}
