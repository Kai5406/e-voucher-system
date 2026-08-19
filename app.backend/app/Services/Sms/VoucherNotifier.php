<?php

namespace App\Services\Sms;

use App\Models\OutboxMessage;
use App\Models\Redemption;
use App\Models\Voucher;

/**
 * Beneficiary-facing SMS alerts for the voucher lifecycle.
 *
 * The control this implements is citizen verification: a farmer who is told, at
 * the moment it happens, that a voucher was issued in their name or redeemed at
 * a named shop can dispute it while the trail is still warm. That only works if
 * the alert is prompt and names the shop — a generic "a transaction occurred"
 * gives the beneficiary nothing to act on.
 *
 * Every method is fire-and-forget by construction (queued downstream) and
 * returns whether the alert was queued, so callers can record that in the audit
 * trail without having to care why it was not.
 */
class VoucherNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    /**
     * Alert the beneficiary that a voucher has been issued in their name.
     */
    public function voucherIssued(Voucher $voucher): bool
    {
        $farmer = $voucher->farmer;

        if ($farmer === null) {
            return false;
        }

        return $this->dispatcher->send(
            to: $farmer->phone,
            templateCode: 'VOUCHER_ISSUED',
            variables: [
                'farmer_name' => $this->firstName($farmer->full_name),
                'voucher_code' => $voucher->voucher_code,
                'entitlement' => $this->entitlement($voucher),
                'package_name' => $voucher->package?->name ?? $voucher->package_type,
                'season' => $voucher->season?->name,
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
        ) !== null;
    }

    /**
     * The entitlement, spelled out — "NPK 50kg, Urea 50kg, Maize seed 5kg".
     *
     * For a beneficiary with no paper voucher and no app, this SMS is the only
     * record of what they are owed, and a dealer short-measuring a sack is only
     * disputable if the farmer was told the quantity up front. Falls back to the
     * package name when a package has no items captured.
     */
    private function entitlement(Voucher $voucher): string
    {
        $package = $voucher->package;

        $items = $package?->items
            ->map(fn ($item): string => trim(
                $item->input_name.' '.$this->quantity($item->quantity).($item->unit ?? '')
            ))
            ->filter()
            ->values();

        if ($items === null || $items->isEmpty()) {
            return $package?->name ?? $voucher->package_type ?? 'see your extension officer';
        }

        return $items->implode(', ');
    }

    /**
     * Drop the trailing zeros a float carries — "50" reads as a quantity,
     * "50.00" reads as a price, and every wasted character is billable.
     */
    private function quantity(float|int|null $quantity): string
    {
        if ($quantity === null) {
            return '';
        }

        return rtrim(rtrim(number_format((float) $quantity, 2, '.', ''), '0'), '.');
    }

    /**
     * Alert the beneficiary that their voucher was redeemed, naming the shop and
     * the time so an unauthorised redemption is immediately recognisable as one.
     */
    public function voucherRedeemed(Redemption $redemption): bool
    {
        $voucher = $redemption->voucher;
        $farmer = $voucher?->farmer;

        if ($voucher === null || $farmer === null) {
            return false;
        }

        return $this->dispatcher->send(
            to: $farmer->phone,
            templateCode: 'VOUCHER_REDEEMED',
            variables: [
                'farmer_name' => $this->firstName($farmer->full_name),
                'voucher_code' => $voucher->voucher_code,
                'dealer_name' => $redemption->agroDealer?->shop_name ?? 'an accredited dealer',
                'redeemed_at' => $redemption->redeemed_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
        ) !== null;
    }

    /**
     * Alert the beneficiary that their voucher was cancelled, so they do not
     * travel to a shop with a voucher that will be refused on arrival.
     */
    public function voucherCancelled(Voucher $voucher): bool
    {
        $farmer = $voucher->farmer;

        if ($farmer === null) {
            return false;
        }

        return $this->dispatcher->send(
            to: $farmer->phone,
            templateCode: 'VOUCHER_CANCELLED',
            variables: [
                'farmer_name' => $this->firstName($farmer->full_name),
                'voucher_code' => $voucher->voucher_code,
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
        ) !== null;
    }

    /**
     * Address the beneficiary by first name only — full names run long enough to
     * push a template past the 160-character single-segment limit, which doubles
     * the airtime cost of every message at FISP volumes.
     */
    private function firstName(?string $fullName): string
    {
        $first = trim(explode(' ', trim((string) $fullName))[0] ?? '');

        return $first !== '' ? $first : 'Farmer';
    }
}
