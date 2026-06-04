<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'season_id' => $this->season_id,
            'season' => $this->whenLoaded('season', fn () => [
                'id' => $this->season->id,
                'name' => $this->season->name,
                'year' => $this->season->year,
            ]),
            'name' => $this->name,
            'type' => $this->type,
            'is_active' => $this->is_active,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'input_name' => $item->input_name,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
                'order' => $item->order,
            ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
