<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'is_active' => (bool) $this->is_active,
            'selling_points_count' => $this->whenCounted('sellingPoints'),
            'selling_points' => $this->whenLoaded('sellingPoints', fn () => $this->sellingPoints->map(fn ($point) => [
                'id' => $point->id,
                'shop_code' => $point->shop_code,
                'shop_name' => $point->shop_name,
                'user' => $point->user ? ['id' => $point->user->id, 'name' => $point->user->name] : null,
            ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
