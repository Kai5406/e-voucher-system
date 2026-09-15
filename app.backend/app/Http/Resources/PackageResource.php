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
            // The entitlement axes this package fills. One for a single type;
            // whatever the combo was configured with otherwise.
            'covers' => $this->covers(),
            'is_active' => $this->is_active,
            'allows_partial_redemption' => (bool) $this->allows_partial_redemption,
            // Once a voucher exists the items are frozen — the form greys them
            // out rather than letting an edit be refused on save.
            'has_vouchers' => $this->when(
                $this->relationLoaded('vouchers') || array_key_exists('vouchers_count', $this->getAttributes()),
                fn () => array_key_exists('vouchers_count', $this->getAttributes())
                    ? (int) $this->vouchers_count > 0
                    : $this->vouchers->isNotEmpty(),
            ),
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
