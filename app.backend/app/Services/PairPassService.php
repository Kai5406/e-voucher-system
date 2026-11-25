<?php

namespace App\Services;

use App\Models\RedemptionPairPass;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Shared voucher numbers are served together (PMU, November 2026).
 *
 * Under PMU's serials two members hold one number. When the office keeps
 * "pairs together" on, both must stand at the counter: each passes their own
 * PIN and their own identity check, and only then is either served. The pass
 * is the server's record that this happened, at this counter, for this user,
 * within the last few minutes.
 *
 * What the pass does NOT do is stand in for each member's own check at the
 * hand-over. Each redemption still quotes its own ticket, which is spent
 * there; the pass only proves the partner was checked too.
 */
class PairPassService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly VoucherLookupService $lookup,
        private readonly RedemptionVerificationService $verification,
        private readonly VoucherPinService $pins,
    ) {}

    /**
     * Check every member still to be served under [$number], and issue a pass.
     *
     * @param  list<array<string, mixed>>  $members  one entry per member: voucher_id plus the
     *                                               same verification fields as a redemption, and pin
     */
    public function issue(string $number, array $members, User $user): RedemptionPairPass
    {
        $waiting = $this->waitingMembers($number);

        if ($waiting->count() < 2) {
            throw ValidationException::withMessages([
                'voucher_number' => 'Only one member under this number still has something to collect, so they can be served on their own.',
            ]);
        }

        $sent = collect($members)->keyBy(fn (array $m): string => (string) ($m['voucher_id'] ?? ''));
        $missing = $waiting->reject(fn (Voucher $v): bool => $sent->has($v->getKey()));

        if ($missing->isNotEmpty() || $sent->count() !== $waiting->count()) {
            throw ValidationException::withMessages([
                'members' => 'Both members must be checked together. Waiting: '
                    .$waiting->map(fn (Voucher $v) => $v->farmer?->full_name ?? $v->voucher_code)->join(', ').'.',
            ]);
        }

        // Every check runs, in order, before the pass exists. A refusal names
        // the member, so the dealer knows whose finger or PIN to try again.
        foreach ($waiting as $voucher) {
            $member = $sent->get($voucher->getKey());
            $name = $voucher->farmer?->full_name ?? $voucher->voucher_code;

            try {
                $this->verification->check($member, $voucher, null, $user);

                if ($this->settings->pinRequired() || filled($member['pin'] ?? null)) {
                    $this->pins->verify($voucher, $member['pin'] ?? null, $user);
                }
            } catch (ValidationException $refused) {
                throw ValidationException::withMessages([
                    'members' => $name.': '.collect($refused->errors())->flatten()->first(),
                ]);
            }
        }

        $pass = RedemptionPairPass::query()->create([
            'voucher_number' => $number,
            'voucher_ids' => $waiting->map(fn (Voucher $v) => $v->getKey())->values()->all(),
            'issued_to_id' => $user->getKey(),
            'expires_at' => now()->addMinutes((int) config('redemptions.verification_ticket_minutes', 15)),
        ]);

        Auditor::log('redemption.pair_checked', null, [
            'voucher_number' => $number,
            'voucher_ids' => $pass->voucher_ids,
            'pass_id' => $pass->getKey(),
        ], $user, module: 'redemptions');

        return $pass;
    }

    /**
     * Refuse a hand-over of a shared-number member whose partner has not
     * been checked with them, when the office requires pairs together.
     */
    public function assertCovered(Voucher $voucher, ?string $passId, ?User $user): void
    {
        if (! $this->settings->pairsTogether() || blank($voucher->voucher_number)) {
            return;
        }

        // The partner has nothing left to collect: there is nobody to wait for.
        $partners = $this->waitingMembers((string) $voucher->voucher_number)
            ->reject(fn (Voucher $v): bool => $v->is($voucher));
        if ($partners->isEmpty()) {
            return;
        }

        $pass = is_string($passId) && $passId !== ''
            ? RedemptionPairPass::query()->find($passId)
            : null;

        $good = $pass !== null
            && $pass->isLive()
            && $pass->covers($voucher->getKey())
            && $pass->voucher_number === $voucher->voucher_number
            && $user !== null
            && $pass->issued_to_id === $user->getKey();

        if (! $good) {
            throw ValidationException::withMessages([
                'pair_pass_id' => 'This voucher number is shared. Both members must be here and checked, '
                    .'each with their own PIN and fingerprint, before either is served.',
            ]);
        }
    }

    /**
     * The members under a shared number who still have something to collect.
     *
     * @return Collection<int, Voucher>
     */
    private function waitingMembers(string $number): Collection
    {
        return $this->lookup->members($number)
            ->load(['package.items', 'redemptions'])
            ->filter(fn (Voucher $v): bool => $v->isOpen()
                && ($v->package?->items->count() ?? 0) > $v->redemptions->count())
            ->values();
    }
}
