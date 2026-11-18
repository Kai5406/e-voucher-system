<?php

namespace App\Http\Resources;

use App\Services\BiometricService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FarmerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'farmer_code' => $this->farmer_code,
            // Echoed so an offline client can match the row back to the
            // capture in its own outbox without keeping a second index.
            'client_reference' => $this->client_reference,
            'group_id' => $this->group_id,
            'group' => $this->whenLoaded('group', fn () => [
                'id' => $this->group->id,
                'name' => $this->group->name,
                'group_code' => $this->group->group_code,
                'language' => $this->group->language?->value,
                'language_label' => $this->group->language?->label(),
                'district' => $this->group->relationLoaded('district') && $this->group->district ? [
                    'id' => $this->group->district->id,
                    'code' => $this->group->district->code,
                    'vote_code' => $this->group->district->vote_code,
                    'name' => $this->group->district->name,
                ] : null,
                'epa' => $this->group->relationLoaded('epa') && $this->group->epa ? [
                    'id' => $this->group->epa->id,
                    'code' => $this->group->epa->code,
                    'name' => $this->group->epa->name,
                ] : null,
            ]),

            // Farmer-level location chain — TA → GVH → Village (customary)
            // and Section (extension). EPA is derived from section's parent.
            'ta_id' => $this->ta_id,
            'traditional_authority' => $this->whenLoaded('traditionalAuthority', fn () => $this->traditionalAuthority ? [
                'id' => $this->traditionalAuthority->id,
                'code' => $this->traditionalAuthority->code,
                'name' => $this->traditionalAuthority->name,
            ] : null),
            'gvh_id' => $this->gvh_id,
            'group_village_head' => $this->whenLoaded('groupVillageHead', fn () => $this->groupVillageHead ? [
                'id' => $this->groupVillageHead->id,
                'code' => $this->groupVillageHead->code,
                'name' => $this->groupVillageHead->name,
            ] : null),
            'village_id' => $this->village_id,
            'village' => $this->whenLoaded('village', fn () => $this->village ? [
                'id' => $this->village->id,
                'code' => $this->village->code,
                'name' => $this->village->name,
            ] : null),
            'section_id' => $this->section_id,
            'section' => $this->whenLoaded('section', fn () => $this->section ? [
                'id' => $this->section->id,
                'code' => $this->section->code,
                'name' => $this->section->name,
                'epa_name' => $this->section->relationLoaded('extensionPlanningArea')
                    ? $this->section->extensionPlanningArea?->name
                    : null,
            ] : null),
            'full_name' => $this->full_name,
            'national_id' => $this->national_id,
            'phone' => $this->phone,
            // Who answers that phone, and whether the number is usable at
            // all. The console needs both to explain a message that never
            // arrived; see App\Enums\PhoneOwnership.
            'phone_belongs_to' => $this->phone_belongs_to?->value,
            'phone_owner_name' => $this->phone_owner_name,
            'phone_well_formed' => (bool) $this->phone_well_formed,
            'phone_reaches_beneficiary' => $this->phone_belongs_to?->reachesBeneficiary() ?? true,
            // `language` is the farmer's own choice (null = as the group);
            // `sms_language` is what they are actually texted in.
            'language' => $this->language?->value,
            'sms_language' => $this->smsLanguage()->value,
            'sms_language_label' => $this->smsLanguage()->label(),
            'gender' => $this->gender,
            'age' => $this->age,
            'household_size' => $this->household_size,
            'farm_size_ha' => $this->farm_size_ha,
            'disability_status' => $this->disability_status,
            // Whether fingerprints are on file, as a count only. The
            // templates themselves are served by one dedicated endpoint and
            // are never part of a farmer payload; see FarmerFingerprint.
            'fingerprint_count' => $this->whenCounted('fingerprints'),
            // How many the programme asks for, so a list can say "2 of 3".
            'fingerprints_required' => app(BiometricService::class)->requiredFingers(),
            'thumb_ref' => $this->thumb_ref,
            'biometric_ref' => $this->biometric_ref,
            'office_role' => $this->office_role,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            // Whether a photograph is on file, never the path and never the
            // bytes. The path would leak the server's storage layout and the
            // bytes would put a face into every export, log and spreadsheet
            // this row ends up in. The image has one route of its own, behind
            // its own permission.
            'has_photo' => filled($this->photo_path),
            'photo_captured_at' => $this->photo_captured_at,
            // Against PMU's list. The farmer record exists to validate that
            // list, so the line it was matched to travels with it.
            // `when`, not `whenLoaded`: the latter returns null without asking
            // whenever the person has no line, which is the case that matters.
            'roster_status' => $this->when($this->relationLoaded('rosterEntry'), fn () => $this->rosterStatus()),
            'roster_entry' => $this->whenLoaded('rosterEntry', fn () => $this->rosterEntry === null ? null : [
                'id' => $this->rosterEntry->id,
                'serial' => $this->rosterEntry->source_serial,
                'name' => $this->rosterEntry->source_name,
            ]),
            'roster_checked_at' => $this->roster_checked_at,
            // Redone after verification, under a permit; see RecaptureService.
            'recaptured_at' => $this->recaptured_at,
            'recapture_count' => (int) $this->recapture_count,
            // Changed on the console after verification; kept in the trail.
            'edited_on_web' => (bool) ($this->edited_on_web ?? false),
            'roster_check_note' => $this->roster_check_note,
            'validation_status' => $this->validation_status,
            'allocation_status' => $this->allocation_status,
            'validation_note' => $this->validation_note,
            'validated_by_id' => $this->validated_by_id,
            'registered_by_id' => $this->registered_by_id,
            // Names for the farmer's own page; a list does not load them.
            'registered_by' => $this->whenLoaded('registeredBy', fn () => $this->registeredBy?->only(['id', 'name'])),
            'validated_by' => $this->whenLoaded('validatedBy', fn () => $this->validatedBy?->only(['id', 'name'])),
            'roster_checked_by' => $this->whenLoaded('rosterCheckedBy', fn () => $this->rosterCheckedBy?->only(['id', 'name'])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
