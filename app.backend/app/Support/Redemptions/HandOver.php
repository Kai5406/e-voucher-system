<?php

namespace App\Support\Redemptions;

use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\PackageItem;
use App\Models\Redemption;
use App\Models\User;
use App\Models\Voucher;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What one request handed over: the redemption rows it created (one per
 * input), the voucher as it stands afterwards, and what is still owed.
 *
 * This is the answer to POST /redemptions. It is not a table: a "visit" is
 * only the set of transactions that happened to share a request, and the
 * record of each input stands on its own.
 */
final readonly class HandOver
{
    /**
     * @param  Collection<int, Redemption>  $redemptions  in package order
     * @param  Collection<int, PackageItem>  $remaining  still outstanding, in package order
     * @param  bool  $replayed  the request had been answered before; these are the original rows
     */
    public function __construct(
        public Voucher $voucher,
        public Collection $redemptions,
        public Collection $remaining,
        public bool $replayed = false,
    ) {}

    public function completesVoucher(): bool
    {
        return $this->redemptions->contains(fn (Redemption $r): bool => $r->completes_voucher);
    }

    /** Every row of one request shares these; read them off the first. */
    private function first(): ?Redemption
    {
        return $this->redemptions->first();
    }

    public function collectedBy(): string
    {
        return $this->first()?->collected_by ?? Redemption::COLLECTED_BY_FARMER;
    }

    public function collector(): ?Farmer
    {
        return $this->first()?->collector;
    }

    public function dealer(): ?AgroDealer
    {
        return $this->first()?->agroDealer;
    }

    public function redeemedBy(): ?User
    {
        return $this->first()?->redeemedBy;
    }

    public function redeemedAt(): ?CarbonInterface
    {
        return $this->first()?->redeemed_at;
    }

    public function clientReference(): ?string
    {
        return $this->first()?->client_reference;
    }
}
