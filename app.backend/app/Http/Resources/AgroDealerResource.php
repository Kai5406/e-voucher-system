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
                // The region rides along so a dealer's place can be read at a
                // glance without a second lookup: "Balaka, Southern".
                'region' => $this->district->relationLoaded('region') && $this->district->region
                    ? ['id' => $this->district->region->id, 'name' => $this->district->region->name]
                    : null,
            ] : null),
            'epa_id' => $this->epa_id,
            'epa' => $this->whenLoaded('epa', fn () => $this->epa ? [
                'id' => $this->epa->id,
                'code' => $this->epa->code,
                'name' => $this->epa->name,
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
            // The agro-dealers (companies) this selling point sells for.
            'suppliers' => $this->whenLoaded('suppliers', fn () => $this->suppliers->map(fn ($supplier) => [
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
            ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
