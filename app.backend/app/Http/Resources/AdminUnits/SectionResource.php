<?php

namespace App\Http\Resources\AdminUnits;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'epa_id' => $this->epa_id,
            'extension_planning_area' => $this->whenLoaded('extensionPlanningArea', fn () => [
                'id' => $this->extensionPlanningArea->id,
                'code' => $this->extensionPlanningArea->code,
                'name' => $this->extensionPlanningArea->name,
                'district' => $this->extensionPlanningArea->relationLoaded('district') ? [
                    'id' => $this->extensionPlanningArea->district?->id,
                    'name' => $this->extensionPlanningArea->district?->name,
                ] : null,
            ]),
            'code' => $this->code,
            'name' => $this->name,
            'villages_count' => $this->whenCounted('villages'),
            'villages' => $this->whenLoaded('villages', fn () => $this->villages->map(fn ($v) => [
                'id' => $v->id,
                'code' => $v->code,
                'name' => $v->name,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
