<?php

namespace App\Services;

use App\Enums\VoucherCodeFormat;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Sms\VoucherNotifier;
use App\Support\VoucherFingerprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoucherService
{
    public function __construct(
        private readonly VoucherNotifier $notifier,
        private readonly VoucherEligibilityService $eligibility,
        private readonly VoucherNumberService $numbers,
    ) {}

    /**
     * Issue a voucher to a farmer for a package.
     *
     * Eligibility is checked here as well as in the FormRequest, and that is not
     * belt and braces — it is the only check that counts. The request-layer copy
     * runs outside any transaction, so two allocations racing each other both
     * pass it and both insert. This one runs inside, and a partial unique index
     * on (farmer_id, season_id, package_type) catches the last sliver where two
     * transactions interleave between the read and the write.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the farmer is not entitled to this package
     */
    public function allocate(array $data, ?User $allocator = null): Voucher
    {
        $voucher = DB::transaction(function () use ($data, $allocator): Voucher {
            /** @var Farmer $farmer */
            $farmer = Farmer::query()->findOrFail($data['farmer_id']);
            /** @var Package $package */
            $package = Package::query()->findOrFail($data['package_id']);

            $refusal = $this->eligibility->refusalFor($farmer, $package);
            if ($refusal !== null) {
                // Reported against whichever field is actually at fault, so the
                // allocation form can put the message where the user can act.
                throw ValidationException::withMessages([$refusal['field'] => $refusal['message']]);
            }

            $voucher = new Voucher;

            // The format is a programme setting, not a constant — see
            // VoucherNumberService. A sequential number comes off this
            // beneficiary's roster line, which is what makes the number on the
            // printed sheet and the number in the database the same number.
            $number = $this->numbers->forAllocation($farmer);
            $voucher->voucher_code = $number['code'];
            $voucher->voucher_number = VoucherCodeFormat::numberFor($number['code']);
            $voucher->voucher_code_format = $number['format'];
            $voucher->code_from_roster = $number['from_roster'];
            $voucher->season_id = $package->season_id;
            $voucher->package_id = $package->id;
            $voucher->package_type = $package->type;
            foreach (Package::AXES as $axis) {
                $voucher->{Package::coverageColumn($axis)} = (bool) $package->{Package::coverageColumn($axis)};
            }
            $voucher->farmer_id = $farmer->id;
            $voucher->group_id = $farmer->group_id;
            $voucher->status = 'ISSUED';
            $voucher->issued_at = now();
            if ($allocator !== null) {
                $voucher->allocated_by_id = $allocator->getKey();
            }
            $voucher->save();

            // Seal the identity + entitlement snapshot only once the row exists:
            // the fingerprint binds the voucher's own ID, so it cannot be built
            // before the key is assigned. Relations are set explicitly rather
            // than lazy-loaded so the snapshot reflects the rows this
            // transaction just read, not a fresh query outside it.
            $voucher->setRelation('farmer', $farmer);
            $voucher->setRelation('package', $package->load('items'));
            $voucher->qr_payload = VoucherFingerprint::seal($voucher);
            $voucher->save();

            Auditor::log(
                'voucher.allocated',
                $voucher,
                [
                    'farmer_id' => $farmer->id,
                    'farmer_name' => $farmer->full_name,
                    'package_id' => $package->id,
                    'package_name' => $package->name,
                    'package_type' => $package->type,
                    'code_format' => $number['format']->value,
                    // Whether this number was one somebody had already been
                    // handed on paper. Worth knowing when a renumbering later
                    // asks who needs telling.
                    'code_from_roster' => $number['from_roster'],
                ],
                $allocator,
            );

            return $voucher;
        });

        // Alert the beneficiary only once the allocation is durably committed —
        // an SMS sent inside the transaction would survive a rollback and tell a
        // farmer about a voucher that does not exist.
        $this->notifier->voucherIssued($voucher);

        // The member's own PIN, in its own SMS. After the issue message, so
        // the PIN arrives second and reads as belonging to that voucher.
        app(VoucherPinService::class)->issue($voucher, $allocator, 'allocated');

        return $voucher;
    }

    /**
     * Issue the same package to every eligible member of a group.
     *
     * Deliberately **not** one transaction. A twenty-five member group will
     * routinely contain somebody unvalidated, or somebody who already holds the
     * entitlement, and an all-or-nothing run would let one such member block the
     * other twenty-four. So each farmer gets their own transaction and the run
     * reports, per farmer, exactly who it skipped and why.
     *
     * That choice has a consequence worth stating: this method can return having
     * done part of the job. It is safe to run again — the eligibility rule makes
     * a re-run skip everyone it already served — and re-running is the intended
     * way to finish the job once the skipped farmers have been validated.
     *
     * Notifications are unchanged: each voucher is announced to its own
     * beneficiary with its own code, after its own commit, by `allocate()`.
     *
     * @return array{allocated: list<Voucher>, skipped: list<array{farmer_id: string, farmer_name: string, farmer_code: string, reason: string}>, members: int}
     */
    public function allocateToGroup(Group $group, Package $package, ?User $allocator = null): array
    {
        // Re-checked here and not only in the FormRequest: this is the rule that
        // decides whether a whole roster gets vouchers, and a service called
        // from a command or a future endpoint must not be able to sidestep it.
        $refusal = $this->eligibility->groupRefusalFor($group);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['group_id' => $refusal]);
        }

        $members = Farmer::query()
            ->where('group_id', $group->getKey())
            ->orderBy('full_name')
            ->get();

        // Every member belongs to the group just cleared above. Handing them the
        // relation keeps the per-member eligibility check from re-reading it
        // once per farmer.
        $members->each(fn (Farmer $member) => $member->setRelation('group', $group));

        $allocated = [];
        $skipped = [];

        $skip = function (Farmer $farmer, string $reason) use (&$skipped): void {
            $skipped[] = [
                'farmer_id' => (string) $farmer->getKey(),
                'farmer_name' => (string) $farmer->full_name,
                'farmer_code' => (string) $farmer->farmer_code,
                'reason' => $reason,
            ];
        };

        foreach ($members as $farmer) {
            $refusal = $this->eligibility->refusalFor($farmer, $package);
            if ($refusal !== null) {
                $skip($farmer, $refusal['message']);

                continue;
            }

            try {
                $allocated[] = $this->allocate([
                    'farmer_id' => $farmer->getKey(),
                    'package_id' => $package->getKey(),
                ], $allocator);
            } catch (ValidationException $e) {
                // The pre-check said yes and the in-transaction check said no —
                // something changed underneath us. Report it rather than
                // aborting the rest of the group.
                $skip($farmer, collect($e->errors())->flatten()->first() ?? 'Refused.');
            } catch (UniqueConstraintViolationException) {
                // Two runs raced and the database arbitrated. The farmer has
                // their voucher; this run simply was not the one that issued it.
                $skip($farmer, 'Already holds a voucher for this entitlement.');
            }
        }

        Auditor::log(
            'voucher.group_allocated',
            $group,
            [
                'package_id' => $package->getKey(),
                'package_name' => $package->name,
                'package_type' => $package->type,
                'members' => $members->count(),
                'issued' => count($allocated),
                'skipped' => count($skipped),
            ],
            $allocator,
        );

        return [
            'allocated' => $allocated,
            'skipped' => $skipped,
            'members' => $members->count(),
        ];
    }

    /**
     * Withdraw an issued voucher and free the farmer's entitlement.
     *
     * Only an ISSUED voucher can be cancelled. Cancelling a REDEEMED one would
     * hand back an entitlement the beneficiary has already collected against,
     * letting the same farmer be issued a second voucher for goods they have in
     * hand. Reversing a redemption is a different act and needs its own trail.
     *
     * @throws ValidationException when the voucher is not ISSUED
     */
    public function cancel(Voucher $voucher): Voucher
    {
        if ($voucher->status !== 'ISSUED') {
            throw ValidationException::withMessages([
                'status' => match ($voucher->status) {
                    'REDEEMED' => 'This voucher has already been redeemed and cannot be cancelled.',
                    // Inputs have been handed over against it. Cancelling now
                    // would free the entitlement while the farmer holds the
                    // first bag — the outstanding inputs are collected or
                    // they lapse, but the voucher is not withdrawn.
                    'PARTIALLY_REDEEMED' => 'Part of this voucher has already been collected, so it cannot be cancelled.',
                    default => "This voucher is {$voucher->status} and cannot be cancelled.",
                },
            ]);
        }

        $voucher->status = 'CANCELLED';
        $voucher->save();

        Auditor::log('voucher.cancelled', $voucher, ['voucher_code' => $voucher->voucher_code]);

        $this->notifier->voucherCancelled($voucher);

        return $voucher;
    }

    public function delete(Voucher $voucher): void
    {
        Auditor::log('voucher.deleted', $voucher, [
            'voucher_code' => $voucher->voucher_code,
            'status_at_deletion' => $voucher->status,
        ]);
        $voucher->delete();
    }

    /**
     * Voucher codes are built by [VoucherNumberService], not here.
     *
     * This class used to draw them inline. It stopped because the programme
     * now has two formats behind a setting, a pre-generated roster number, and
     * a renumbering path that has to understand all of it — and three copies of
     * the rules would have drifted apart within a month.
     */
}
