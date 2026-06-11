<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_code' => $this->group_code,
            'name' => $this->name,
            'type' => $this->type,

            'district_id' => $this->district_id,
            'district' => $this->whenLoaded('district', fn () => $this->district ? [
                'id' => $this->district->id,
                'code' => $this->district->code,
                'vote_code' => $this->district->vote_code,
                'name' => $this->district->name,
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
            ] : null),

            'chairperson' => [
                'name' => $this->chairperson_name,
                'national_id' => $this->chairperson_national_id,
                'phone' => $this->chairperson_phone,
                'biometric_ref' => $this->chairperson_biometric_ref,
            ],
            'secretary' => [
                'name' => $this->secretary_name,
                'national_id' => $this->secretary_national_id,
                'phone' => $this->secretary_phone,
                'biometric_ref' => $this->secretary_biometric_ref,
            ],
            'treasurer' => [
                'name' => $this->treasurer_name,
                'national_id' => $this->treasurer_national_id,
                'phone' => $this->treasurer_phone,
                'biometric_ref' => $this->treasurer_biometric_ref,
            ],

            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'status' => $this->status,
            'max_members' => $this->max_members,

            'validation_status' => $this->validation_status,
            'validated_at' => $this->validated_at,
            'validated_by_id' => $this->validated_by_id,
            'validation_note' => $this->validation_note,

            'registered_by_id' => $this->registered_by_id,
            'farmers_count' => $this->when(
                $this->farmers_count !== null,
                fn () => (int) $this->farmers_count,
            ),
            'redeemed_vouchers_count' => $this->when(
                $this->redeemed_vouchers_count !== null,
                fn () => (int) $this->redeemed_vouchers_count,
            ),
            'farmers' => $this->whenLoaded('farmers', fn () => $this->farmers->map(fn ($farmer) => [
                'id' => $farmer->id,
                'farmer_code' => $farmer->farmer_code,
                'full_name' => $farmer->full_name,
                'national_id' => $farmer->national_id,
                'phone' => $farmer->phone,
                'gender' => $farmer->gender,
                'age' => $farmer->age,
                'household_size' => $farmer->household_size,
                'farm_size_ha' => $farmer->farm_size_ha,
                'disability_status' => $farmer->disability_status,
                'biometric_ref' => $farmer->biometric_ref,
                'office_role' => $farmer->office_role,
                'validation_status' => $farmer->validation_status,
                'allocation_status' => $farmer->allocation_status ?? 'NONE',
            ])->values()),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
