<?php

namespace App\Http\Resources\AdminUnits;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EpaResource extends JsonResource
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
            'sections_count' => $this->whenCounted('sections'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
