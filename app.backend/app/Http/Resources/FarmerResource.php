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
