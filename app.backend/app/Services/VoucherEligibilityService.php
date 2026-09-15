<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Voucher;

/**
 * Decides whether a farmer may be issued a voucher for a package.
 *
 * The rule is per **entitlement axis**, not per package row. A season can carry
 * a fertilizer pack, a seeds pack and a pesticides pack, and a beneficiary is
 * meant to receive one of each — so "one voucher per farmer per season" would
 * be wrong. What must never happen is the same axis twice: two fertilizer
 * vouchers in one season is a double entitlement, whether they came from the
 * same package row or two different ones. A COMBO covers whichever axes it
 * was configured with and conflicts with anything that overlaps them.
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
    // PARTIALLY_REDEEMED is live for the same reason REDEEMED is: goods have
    // been handed over against it. Leaving it out would let a farmer who has
    // collected the first bag be issued the same entitlement again.
    public const ACTIVE_STATUSES = ['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED'];

    /**
     * The voucher already standing in the way, or null if the farmer is clear.
     *
     * A voucher is in the way when it is live and covers any axis the package
     * covers. The coverage is read off the voucher, not its package, because
     * that is what was true when it was issued.
     */
    public function conflictFor(string $farmerId, Package $package): ?Voucher
    {
        $axes = $package->covers();
        if ($axes === []) {
            return null;
        }

        return Voucher::query()
            ->where('farmer_id', $farmerId)
            ->where('season_id', $package->season_id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where(function ($query) use ($axes): void {
                foreach ($axes as $axis) {
                    $query->orWhere(Voucher::coverageColumn($axis), true);
                }
            })
            ->first();
    }

    /**
     * Why this group cannot receive a run at all.
     *
     * Categorically different from the per-farmer refusals below. Those are
     * reported against individual members and the run carries on — some members
     * not being ready is the normal case, and blocking the other twenty-four
     * over one of them would be useless. A group that has not been cleared is
     * the opposite: it refuses the whole call, because validation is the step
     * where somebody confirms this membership actually exists. Issuing against
     * an unvalidated roster puts vouchers into a list nobody has checked.
     */
    public function groupRefusalFor(Group $group): ?string
    {
        if ($group->validation_status !== 'VALIDATED') {
            return 'This group has not been validated yet. A group must be validated before '
                .'vouchers can be allocated to its members.';
        }

        if ($group->status !== 'ACTIVE') {
            return 'This group is suspended. Reactivate it before allocating vouchers.';
        }

        return null;
    }

    /**
     * The farmer is not in a state to receive anything at all.
     *
     * Each status gets its own sentence because each implies a different next
     * move: a pending farmer needs somebody to validate them, a rejected one
     * needs the rejection revisited, and a deregistered one is out of the
     * programme entirely. "Farmer must be validated" covered all three and
     * helped with none of them.
     */
    public function unvalidatedReason(Farmer $farmer): ?string
    {
        return match ($farmer->validation_status) {
            'VALIDATED' => null,
            'REJECTED' => 'This farmer\'s registration was rejected, so no voucher can be issued. '
                .'Revisit the validation decision first if that was a mistake.',
            'DEREGISTERED' => 'This farmer has been deregistered from the programme and cannot '
                .'receive a voucher.',
            default => 'This farmer has not been validated yet. Validate the registration before '
                .'allocating a voucher.',
        };
    }

    /**
     * The farmer is fine in themselves, but the group they belong to is not.
     *
     * No member of an unvalidated group can be issued to, however well
     * validated they are personally. Group validation is what confirms the
     * roster is real, and a validated individual sitting inside an unchecked
     * roster is still an unchecked roster.
     */
    public function groupReasonFor(Farmer $farmer): ?string
    {
        $group = $farmer->relationLoaded('group')
            ? $farmer->group
            : $farmer->group()->first();

        if ($group === null || $this->groupRefusalFor($group) === null) {
            return null;
        }

        // Named, because "the group" is not a thing the officer can go and
        // look up from an error message.
        return $group->validation_status !== 'VALIDATED'
            ? "This farmer's group ({$group->name}) has not been validated yet. A group must be "
                .'validated before any of its members can receive a voucher.'
            : "This farmer's group ({$group->name}) is suspended, so its members cannot receive "
                .'vouchers.';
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

        // Name the voucher in the way, and the axis it blocks on. Without it
        // the officer is told "no" and has to go hunting for which allocation
        // is blocking them.
        $overlap = array_values(array_intersect($package->covers(), $conflict->covers()));

        return $conflict->package_type === $package->type
            ? "Already holds {$conflict->package_type} voucher {$conflict->voucher_code} for this season."
            : "Already holds {$conflict->package_type} voucher {$conflict->voucher_code}, which already covers "
                .Package::describeAxes($overlap).'.';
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
        // The group comes first deliberately. It is the broader blocker: if the
        // group is not cleared, validating this one farmer achieves nothing, and
        // reporting their personal status first would send the officer off to
        // do a job that leaves them exactly as stuck.
        $groupReason = $this->groupReasonFor($farmer);
        if ($groupReason !== null) {
            return ['field' => 'farmer_id', 'message' => $groupReason];
        }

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
