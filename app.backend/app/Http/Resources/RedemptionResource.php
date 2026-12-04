<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One input handed over — the transaction a list row, a CSV line and a
 * dealer's ledger all count. A voucher collected in full has as many of
 * these as its package has items.
 */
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
            'package_item_id' => $this->package_item_id,
            // Snapshot at the time of collection, not a lookup: the record
            // keeps saying what went out even if the package is renamed.
            'input_name' => $this->input_name,
            'unit' => $this->unit,
            'quantity' => $this->quantity,
            'label' => $this->label(),
            'agro_dealer_id' => $this->agro_dealer_id,
            'redeemed_by_user_id' => $this->redeemed_by_user_id,
            'collected_by' => $this->collected_by,
            'collected_by_farmer_id' => $this->collected_by_farmer_id,
            'completes_voucher' => (bool) $this->completes_voucher,
            // How the collector was proved. A null method is not rendered as a
            // blank or a tick: `verification_summary` says in words that this
            // hand-over predates the rule, because a reader who cannot tell
            // "checked" from "never asked" will assume the first.
            'verification' => [
                'method' => $this->verification_method?->value,
                'method_label' => $this->verification_method?->label(),
                'summary' => $this->verificationSummary(),
                'policy' => $this->verification_policy?->value,
                'score' => $this->verification_score,
                'finger' => $this->verification_finger,
                'note' => $this->verification_note,
                'overridden' => (bool) $this->verification_overridden,
                'offline' => (bool) $this->verification_offline,
                'ticket_id' => $this->verification_ticket_id,
                // True only for rows written before phase 3. Named so a UI can
                // say so plainly rather than inventing its own wording.
                'recorded' => $this->verification_method !== null,
            ],
            'client_reference' => $this->client_reference,
            'collector' => $this->whenLoaded('collector', fn () => $this->collector ? [
                'id' => $this->collector->id,
                'full_name' => $this->collector->full_name,
                'farmer_code' => $this->collector->farmer_code,
                'office_role' => $this->collector->office_role,
            ] : null),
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
                'farmer' => $this->voucher->relationLoaded('farmer') && $this->voucher->farmer ? [
                    'id' => $this->voucher->farmer->id,
                    'full_name' => $this->voucher->farmer->full_name,
                    'farmer_code' => $this->voucher->farmer->farmer_code,
                    'group' => $this->voucher->farmer->relationLoaded('group') && $this->voucher->farmer->group ? [
                        'id' => $this->voucher->farmer->group->id,
                        'name' => $this->voucher->farmer->group->name,
                        'district' => $this->voucher->farmer->group->district?->name,
                        'epa' => $this->voucher->farmer->group->epa?->name,
                    ] : null,
                ] : null,
            ]),
            'agro_dealer' => $this->whenLoaded('agroDealer', fn () => [
                'id' => $this->agroDealer->id,
                'shop_code' => $this->agroDealer->shop_code,
                'shop_name' => $this->agroDealer->shop_name,
            ]),
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'code' => $this->supplier->code,
                'name' => $this->supplier->name,
            ] : null),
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
