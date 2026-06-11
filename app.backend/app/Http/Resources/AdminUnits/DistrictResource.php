<?php

namespace App\Http\Resources\AdminUnits;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DistrictResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'region_id' => $this->region_id,
            'region' => $this->whenLoaded('region', fn () => [
                'id' => $this->region->id,
                'code' => $this->region->code,
                'name' => $this->region->name,
            ]),
            'code' => $this->code,
            'vote_code' => $this->vote_code,
            'name' => $this->name,
            'sort_order' => $this->sort_order,
            'epas_count' => $this->whenCounted('extensionPlanningAreas'),
            'tas_count' => $this->whenCounted('traditionalAuthorities'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
