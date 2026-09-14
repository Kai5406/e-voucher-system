<?php

namespace App\Http\Resources;

use App\Models\PackageItem;
use App\Models\Redemption;
use App\Support\Redemptions\HandOver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The answer to POST /redemptions: the transactions this request wrote, one
 * per input, plus the voucher as it now stands and what is still owed.
 *
 * `voucher`, `agro_dealer` and `redeemed_by` sit at the top level so a slip
 * can print them once; they are the same on every row underneath.
 *
 * @property-read HandOver $resource
 */
class HandOverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $handOver = $this->resource;
        $voucher = $handOver->voucher;
        $dealer = $handOver->dealer();
        $user = $handOver->redeemedBy();
        $collector = $handOver->collector();

        return [
            'voucher' => [
                'id' => $voucher->id,
                'voucher_code' => $voucher->voucher_code,
                'package_type' => $voucher->package_type,
                'status' => $voucher->status,
                'farmer_id' => $voucher->farmer_id,
                'redeemed_at' => $voucher->redeemed_at,
            ],
            'redemptions' => $handOver->redemptions
                ->map(fn (Redemption $row) => RedemptionResource::make($row)->resolve($request))
                ->values()
                ->all(),
            'remaining' => $handOver->remaining->map(fn (PackageItem $item) => [
                'package_item_id' => $item->id,
                'input_name' => $item->input_name,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
            ])->values()->all(),
            'completes_voucher' => $handOver->completesVoucher(),
            'replayed' => $handOver->replayed,
            'collected_by' => $handOver->collectedBy(),
            'collector' => $collector ? [
                'id' => $collector->id,
                'full_name' => $collector->full_name,
                'farmer_code' => $collector->farmer_code,
                'office_role' => $collector->office_role,
            ] : null,
            'client_reference' => $handOver->clientReference(),
            'redeemed_at' => $handOver->redeemedAt(),
            'agro_dealer' => $dealer ? [
                'id' => $dealer->id,
                'shop_code' => $dealer->shop_code,
                'shop_name' => $dealer->shop_name,
            ] : null,
            'redeemed_by' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ] : null,
        ];
    }
}
