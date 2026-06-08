<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RedemptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'voucher_id' => $this->voucher_id,
            'agro_dealer_id' => $this->agro_dealer_id,
            'redeemed_by_user_id' => $this->redeemed_by_user_id,
            'channel' => $this->channel,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'notes' => $this->notes,
            'redeemed_at' => $this->redeemed_at,
            'voucher' => $this->whenLoaded('voucher', fn () => [
                'id' => $this->voucher->id,
                'voucher_code' => $this->voucher->voucher_code,
                'package_type' => $this->voucher->package_type,
                'status' => $this->voucher->status,
                'farmer_id' => $this->voucher->farmer_id,
            ]),
            'agro_dealer' => $this->whenLoaded('agroDealer', fn () => [
                'id' => $this->agroDealer->id,
                'shop_code' => $this->agroDealer->shop_code,
                'shop_name' => $this->agroDealer->shop_name,
            ]),
            // Stakeholder request: the redemption receipt must show the human who
            // confirmed it (the dealer-side user logged in at the till), with a
            // signature line below. The user is loaded only when explicitly
            // eager-loaded by the controller — list/index responses skip it for
            // speed, while view + post-redemption responses include it.
            'redeemed_by' => $this->whenLoaded('redeemedBy', fn () => $this->redeemedBy ? [
                'id' => $this->redeemedBy->id,
                'name' => $this->redeemedBy->name,
                'email' => $this->redeemedBy->email,
            ] : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
