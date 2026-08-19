<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SmsLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'recipient' => $this->recipient,
            'message' => $this->message,
            'template_code' => $this->template_code,
            'gateway' => $this->gateway,
            'message_id' => $this->message_id,

            // The normalized lifecycle is what the UI filters and colours on;
            // the raw provider status sits beside it for support escalations,
            // where the carrier will ask for their own wording back.
            'delivery_status' => $this->delivery_status?->value,
            'delivery_status_label' => $this->delivery_status?->label(),
            'provider_status' => $this->status,
            'status_code' => $this->status_code,
            'failure_reason' => $this->failure_reason,
            'delivered_at' => $this->delivered_at,

            'cost' => $this->cost,
            'cost_value' => $this->cost_value,
            'currency' => $this->currency,

            'voucher_id' => $this->voucher_id,
            'farmer_id' => $this->farmer_id,
            'voucher' => $this->whenLoaded('voucher', fn () => $this->voucher ? [
                'id' => $this->voucher->id,
                'voucher_code' => $this->voucher->voucher_code,
                'status' => $this->voucher->status,
            ] : null),
            'farmer' => $this->whenLoaded('farmer', fn () => $this->farmer ? [
                'id' => $this->farmer->id,
                'farmer_code' => $this->farmer->farmer_code,
                'full_name' => $this->farmer->full_name,
            ] : null),

            'created_at' => $this->created_at,
        ];
    }
}
