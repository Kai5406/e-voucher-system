<?php

namespace App\Http\Resources\AdminUnits;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'district_id' => $this->district_id,
            'district' => $this->whenLoaded('district', fn () => [
                'id' => $this->district->id,
                'code' => $this->district->code,
                'name' => $this->district->name,
            ]),
            'code' => $this->code,
            'name' => $this->name,
            'gvhs_count' => $this->whenCounted('groupVillageHeads'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
