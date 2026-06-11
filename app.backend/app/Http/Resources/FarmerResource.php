<?php

namespace App\Http\Resources;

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
            'group_id' => $this->group_id,
            'group' => $this->whenLoaded('group', fn () => [
                'id' => $this->group->id,
                'name' => $this->group->name,
                'group_code' => $this->group->group_code,
                'district' => $this->group->relationLoaded('district') && $this->group->district ? [
                    'id' => $this->group->district->id,
                    'code' => $this->group->district->code,
                    'vote_code' => $this->group->district->vote_code,
                    'name' => $this->group->district->name,
                ] : null,
                'village' => $this->group->relationLoaded('village') && $this->group->village ? [
                    'id' => $this->group->village->id,
                    'code' => $this->group->village->code,
                    'name' => $this->group->village->name,
                ] : null,
                'section' => $this->group->relationLoaded('section') && $this->group->section ? [
                    'id' => $this->group->section->id,
                    'code' => $this->group->section->code,
                    'name' => $this->group->section->name,
                ] : null,
            ]),
            'full_name' => $this->full_name,
            'national_id' => $this->national_id,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'age' => $this->age,
            'household_size' => $this->household_size,
            'farm_size_ha' => $this->farm_size_ha,
            'disability_status' => $this->disability_status,
            'thumb_ref' => $this->thumb_ref,
            'biometric_ref' => $this->biometric_ref,
            'office_role' => $this->office_role,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'validation_status' => $this->validation_status,
            'allocation_status' => $this->allocation_status,
            'validation_note' => $this->validation_note,
            'validated_by_id' => $this->validated_by_id,
            'registered_by_id' => $this->registered_by_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
