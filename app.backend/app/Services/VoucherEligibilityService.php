<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\Package;
use App\Models\Voucher;

/**
 * Decides whether a farmer may be issued a voucher for a package.
 *
 * The rule is per **entitlement axis**, not per package row. A season can carry
 * a fertilizer pack and a seeds pack, and a beneficiary is meant to receive one
 * of each — so "one voucher per farmer per season" would be wrong. What must
 * never happen is the same axis twice: two fertilizer vouchers in one season is
 * a double entitlement, whether they came from the same package row or two
 * different ones. A COMBO covers both axes at once and therefore conflicts with
 * everything.
 *
 * This mirrors {@see AllocationStatusService}, which already reports coverage
 * on exactly these axes. The two must agree: a farmer the report calls FULL is
 * a farmer this service refuses.
 *
 * Cancelling frees the axis. Redeeming does not — the beneficiary has collected,
 * and that is precisely when a second voucher would be worth stealing.
 */
class VoucherEligibilityService
{
    /**
     * Statuses that still occupy an entitlement.
     *
     * Matches AllocationStatusService's filter. `EXPIRED` is declared in the
     * schema comment but nothing in the codebase ever writes it, so it is
     * absent here rather than silently pretended-at.
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = ['ISSUED', 'REDEEMED'];

    /**
     * Package types whose entitlement overlaps the requested one.
     *
     * @var array<string, list<string>>
     */
    private const CONFLICTS = [
        'FERTILIZER' => ['FERTILIZER', 'COMBO'],
        'SEEDS' => ['SEEDS', 'COMBO'],
        'COMBO' => ['FERTILIZER', 'SEEDS', 'COMBO'],
    ];

    /**
     * The voucher already standing in the way, or null if the farmer is clear.
     */
    public function conflictFor(string $farmerId, Package $package): ?Voucher
    {
        return Voucher::query()
            ->where('farmer_id', $farmerId)
            ->where('season_id', $package->season_id)
            ->whereIn('package_type', self::CONFLICTS[$package->type] ?? [$package->type])
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->first();
    }

    /**
     * The farmer is not in a state to receive anything at all.
     */
    public function unvalidatedReason(Farmer $farmer): ?string
    {
        return $farmer->validation_status === 'VALIDATED'
            ? null
            : 'Farmer must be validated before vouchers can be allocated.';
    }

    /**
     * The farmer is fine, but this particular entitlement is already spoken for.
     */
    public function entitlementReason(Farmer $farmer, Package $package): ?string
    {
        $conflict = $this->conflictFor($farmer->getKey(), $package);

        if ($conflict === null) {
            return null;
        }

        // Name the voucher in the way. Without it the officer is told "no" and
        // has to go hunting for which allocation is blocking them.
        return $conflict->package_type === $package->type
            ? "Already holds {$conflict->package_type} voucher {$conflict->voucher_code} for this season."
            : "Already holds {$conflict->package_type} voucher {$conflict->voucher_code}, which covers this entitlement.";
    }

    /**
     * Why this farmer cannot be issued this package, and which field is at
     * fault — an unvalidated farmer is a farmer problem, a clashing entitlement
     * is a package problem, and the allocation form puts the message on the
     * field the user can actually act on.
     *
     * One place, three callers: the create FormRequest, the allocation itself,
     * and the group run that has to say why it skipped somebody. Splitting them
     * is how the three drift apart.
     *
     * @return array{field: string, message: string}|null
     */
    public function refusalFor(Farmer $farmer, Package $package): ?array
    {
        $unvalidated = $this->unvalidatedReason($farmer);
        if ($unvalidated !== null) {
            return ['field' => 'farmer_id', 'message' => $unvalidated];
        }

        $entitled = $this->entitlementReason($farmer, $package);
        if ($entitled !== null) {
            return ['field' => 'package_id', 'message' => $entitled];
        }

        return null;
    }
}
