<?php

namespace App\Http\Resources;

use App\Models\Tenant;
use App\Services\BrandService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An office as the console and the phone see it: who it is and how it looks.
 *
 * @mixin Tenant
 */
class OfficeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'brand' => app(BrandService::class)->forClient($this->resource),
        ];
    }
}
