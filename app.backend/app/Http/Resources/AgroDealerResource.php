<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgroDealerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shop_code' => $this->shop_code,
            'shop_name' => $this->shop_name,
            'owner_name' => $this->owner_name,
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
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'device_type' => $this->device_type,
            'accreditation_status' => $this->accreditation_status,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
