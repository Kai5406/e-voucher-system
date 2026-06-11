<?php

namespace App\Http\Resources\AdminUnits;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GvhResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ta_id' => $this->ta_id,
            'traditional_authority' => $this->whenLoaded('traditionalAuthority', fn () => [
                'id' => $this->traditionalAuthority->id,
                'code' => $this->traditionalAuthority->code,
                'name' => $this->traditionalAuthority->name,
                'district' => $this->traditionalAuthority->relationLoaded('district') ? [
                    'id' => $this->traditionalAuthority->district?->id,
                    'name' => $this->traditionalAuthority->district?->name,
                ] : null,
            ]),
            'code' => $this->code,
            'name' => $this->name,
            'villages_count' => $this->whenCounted('villages'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
