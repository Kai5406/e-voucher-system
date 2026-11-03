<?php

namespace App\Services\Sms;

use App\Models\OutboxMessage;
use App\Models\Redemption;
use App\Models\Voucher;
use App\Support\Redemptions\HandOver;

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
                // The number the member was told, shared or not.
                'voucher_code' => $voucher->voucher_number ?? $voucher->voucher_code,
                'entitlement' => $this->entitlement($voucher),
                'package_name' => $voucher->package?->name ?? $voucher->package_type,
                'season' => $voucher->season?->name,
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
            language: $farmer->smsLanguage()->value,
        ) !== null;
    }

    /**
     * Send a member their own secret PIN. The only place it exists in clear.
     */
    public function voucherPin(Voucher $voucher, string $pin): bool
    {
        $farmer = $voucher->farmer;

        if ($farmer === null) {
            return false;
        }

        return $this->dispatcher->send(
            to: $farmer->phone,
            templateCode: 'VOUCHER_PIN',
            variables: [
                'farmer_name' => $this->firstName($farmer->full_name),
                'voucher_code' => $voucher->voucher_number ?? $voucher->voucher_code,
                'pin' => $pin,
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
            language: $farmer->smsLanguage()->value,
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
     * Alert the beneficiary that the last of their inputs was collected,
     * naming the shop and the time so an unauthorised redemption is
     * immediately recognisable as one.
     *
     * One message per hand-over, whatever it contained: three bags collected
     * together are three transactions but one text.
     */
    public function voucherRedeemed(HandOver $handOver): bool
    {
        $voucher = $handOver->voucher;
        $farmer = $voucher->farmer;

        if ($farmer === null) {
            return false;
        }

        return $this->dispatcher->send(
            to: $farmer->phone,
            templateCode: 'VOUCHER_REDEEMED',
            variables: [
                'farmer_name' => $this->firstName($farmer->full_name),
                // The number the member was told, shared or not.
                'voucher_code' => $voucher->voucher_number ?? $voucher->voucher_code,
                'dealer_name' => $handOver->dealer()?->shop_name ?? 'an accredited dealer',
                'redeemed_at' => $handOver->redeemedAt()?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
                'collected' => $this->collected($handOver),
                'collected_by' => $this->collectedBy($handOver),
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
            language: $farmer->smsLanguage()->value,
        ) !== null;
    }

    /**
     * Some inputs were collected and some are still owed. The message has to
     * carry the remainder: it is what the farmer takes back to the shop, and
     * the only written record they hold of what they are still entitled to.
     */
    public function voucherPartiallyRedeemed(HandOver $handOver): bool
    {
        $voucher = $handOver->voucher;
        $farmer = $voucher->farmer;

        if ($farmer === null) {
            return false;
        }

        return $this->dispatcher->send(
            to: $farmer->phone,
            templateCode: 'VOUCHER_PARTIALLY_REDEEMED',
            variables: [
                'farmer_name' => $this->firstName($farmer->full_name),
                // The number the member was told, shared or not.
                'voucher_code' => $voucher->voucher_number ?? $voucher->voucher_code,
                'dealer_name' => $handOver->dealer()?->shop_name ?? 'an accredited dealer',
                'redeemed_at' => $handOver->redeemedAt()?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i'),
                'collected' => $this->collected($handOver),
                'remaining' => $this->remaining($handOver),
                'collected_by' => $this->collectedBy($handOver),
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
            language: $farmer->smsLanguage()->value,
        ) !== null;
    }

    /** What this hand-over gave out, e.g. "NPK 50kg, Urea 50kg". */
    private function collected(HandOver $handOver): string
    {
        $items = $handOver->redemptions
            ->map(fn (Redemption $row): string => $row->label())
            ->filter()
            ->values();

        return $items->isEmpty() ? 'your inputs' : $items->implode(', ');
    }

    /** What is still owed after it, e.g. "Maize seed 10kg". */
    private function remaining(HandOver $handOver): string
    {
        $items = $handOver->remaining
            ->map(fn ($item): string => trim($item->input_name.' '.$this->quantity($item->quantity).($item->unit ?? '')))
            ->filter()
            ->values();

        return $items->isEmpty() ? 'nothing' : $items->implode(', ');
    }

    /**
     * "you" when the farmer collected, or the leader's name and office, so a
     * farmer who sent nobody can see exactly who claimed to be sent.
     */
    private function collectedBy(HandOver $handOver): string
    {
        if ($handOver->collectedBy() !== Redemption::COLLECTED_BY_GROUP_LEADER) {
            return 'you';
        }

        $leader = $handOver->collector();
        if ($leader === null) {
            return 'your group leader';
        }

        $office = $leader->office_role ? ' ('.ucfirst(strtolower($leader->office_role)).')' : '';

        return $leader->full_name.$office;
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
                // The number the member was told, shared or not.
                'voucher_code' => $voucher->voucher_number ?? $voucher->voucher_code,
                'farmer_id' => $farmer->getKey(),
            ],
            correlationType: OutboxMessage::CORRELATION_VOUCHER,
            correlationId: $voucher->getKey(),
            language: $farmer->smsLanguage()->value,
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
