<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoucherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'voucher_code' => $this->voucher_code,
            'qr_payload' => $this->qr_payload,
            'season_id' => $this->season_id,
            'package_id' => $this->package_id,
            'package_type' => $this->package_type,
            'covers' => $this->covers(),
            'farmer_id' => $this->farmer_id,
            'group_id' => $this->group_id,
            'status' => $this->status,
            'issued_at' => $this->issued_at,
            'redeemed_at' => $this->redeemed_at,
            'expires_at' => $this->expires_at,
            'allocated_by_id' => $this->allocated_by_id,
            'season' => $this->whenLoaded('season', fn () => [
                'id' => $this->season->id,
                'name' => $this->season->name,
                'year' => $this->season->year,
            ]),
            'package' => $this->whenLoaded('package', fn () => [
                'id' => $this->package->id,
                'name' => $this->package->name,
                'type' => $this->package->type,
            ]),
            'farmer' => $this->whenLoaded('farmer', fn () => [
                'id' => $this->farmer->id,
                'full_name' => $this->farmer->full_name,
                'farmer_code' => $this->farmer->farmer_code,
            ]),
            // Each input handed over against this voucher, in order — one
            // row per item, however many visits it took. Only on the show
            // endpoint, where the officer is looking at one voucher.
            'redemptions' => $this->whenLoaded('redemptions', fn () => $this->redemptions->map(fn ($row) => [
                'id' => $row->id,
                'package_item_id' => $row->package_item_id,
                'input_name' => $row->input_name,
                'unit' => $row->unit,
                'quantity' => $row->quantity,
                'redeemed_at' => $row->redeemed_at,
                'completes_voucher' => (bool) $row->completes_voucher,
                'collected_by' => $row->collected_by,
                'collector' => $row->relationLoaded('collector') && $row->collector ? [
                    'full_name' => $row->collector->full_name,
                    'office_role' => $row->collector->office_role,
                ] : null,
                'dealer' => $row->relationLoaded('agroDealer') && $row->agroDealer ? [
                    'shop_name' => $row->agroDealer->shop_name,
                    'shop_code' => $row->agroDealer->shop_code,
                ] : null,
            ])->values()->all()),
            'group' => $this->whenLoaded('group', fn () => [
                'id' => $this->group->id,
                'name' => $this->group->name,
                'group_code' => $this->group->group_code,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
