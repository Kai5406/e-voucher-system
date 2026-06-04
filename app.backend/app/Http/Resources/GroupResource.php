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
            'district' => $this->district,
            'epa' => $this->epa,
            'section' => $this->section,
            'leader_name' => $this->leader_name,
            'leader_national_id' => $this->leader_national_id,
            'leader_phone' => $this->leader_phone,
            'leader_thumb_ref' => $this->leader_thumb_ref,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'status' => $this->status,
            'max_members' => $this->max_members,
            'registered_by_id' => $this->registered_by_id,
            'farmers_count' => $this->when(
                $this->farmers_count !== null,
                fn () => (int) $this->farmers_count,
            ),
            'farmers' => $this->whenLoaded('farmers', fn () => $this->farmers->map(fn ($farmer) => [
                'id' => $farmer->id,
                'farmer_code' => $farmer->farmer_code,
                'full_name' => $farmer->full_name,
                'national_id' => $farmer->national_id,
                'phone' => $farmer->phone,
                'validation_status' => $farmer->validation_status,
            ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
