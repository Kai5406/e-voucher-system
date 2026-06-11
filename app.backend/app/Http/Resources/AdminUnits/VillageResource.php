<?php

namespace App\Http\Resources\AdminUnits;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VillageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gvh_id' => $this->gvh_id,
            'group_village_head' => $this->whenLoaded('groupVillageHead', fn () => [
                'id' => $this->groupVillageHead->id,
                'code' => $this->groupVillageHead->code,
                'name' => $this->groupVillageHead->name,
                'traditional_authority' => $this->groupVillageHead->relationLoaded('traditionalAuthority') ? [
                    'id' => $this->groupVillageHead->traditionalAuthority?->id,
                    'name' => $this->groupVillageHead->traditionalAuthority?->name,
                    'district' => $this->groupVillageHead->traditionalAuthority?->relationLoaded('district') ? [
                        'id' => $this->groupVillageHead->traditionalAuthority?->district?->id,
                        'name' => $this->groupVillageHead->traditionalAuthority?->district?->name,
                    ] : null,
                ] : null,
            ]),
            'code' => $this->code,
            'name' => $this->name,
            'sections_count' => $this->whenCounted('sections'),
            'sections' => $this->whenLoaded('sections', fn () => $this->sections->map(fn ($s) => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
