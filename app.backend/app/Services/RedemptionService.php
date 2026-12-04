<?php

namespace App\Services;

use App\Models\AgroDealer;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\PackageItem;
use App\Models\Redemption;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Sms\VoucherNotifier;
use App\Support\Redemptions\HandOver;
use App\Support\Redemptions\VerifiedBy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hands over inputs against a voucher.
 *
 * The unit of redemption is the package item — a bag, not a kilogram — and
 * every item is its own transaction: one Redemption row each, even when the
 * whole package goes out in one visit. A package configured to allow it can
 * be collected over several visits, one or more items at a time; one that is
 * not must be collected whole. Either way the same item can never be handed
 * over twice, and the database holds that rule as well as this class does.
 *
 * Who collected is recorded on every row. The programme's fallback when a
 * farmer cannot be verified in person is for an office bearer of their group
 * to collect on their behalf, and that is only acceptable as a matter of
 * record: which leader, of which group, for which member.
 *
 * ## A voucher number is not a password
 *
 * Since phase 3, **how the collector was proved** is recorded on every row
 * too, and a hand-over with nothing recorded is refused. That rule is not in
 * this class: it is [RedemptionVerificationService], called inside the lock
 * before any row is written, so that a verification refusal means nothing was
 * handed over on the record. Read that class for what the proof does and does
 * not establish.
 *
 * The reason it stopped being optional is the sequential voucher format.
 * `V-7K2M9QX4` was its own password; `MZS014-0001` tells anybody holding it
 * that `MZS014-0002` exists and belongs to the next person on the list.
 */
class RedemptionService
{
    public const UNLINKED_DEALER_MESSAGE =
        'Your account is not linked to an agro-dealer shop. Ask an administrator to link your account in '.
        'Agro-dealers → your shop → Linked user.';

    /** May name the shop a hand-over is booked to. The admin has it through the super-role. */
    public const ANY_SHOP_PERMISSION = 'redemptions.any_shop';

    public function __construct(
        private readonly VoucherNotifier $notifier,
        private readonly RedemptionVerificationService $verification,
        private readonly PairPassService $pairs,
    ) {}

    /**
     * Redeem a voucher, or part of one, at an agro-dealer.
     *
     * @param  array<string, mixed>  $data  voucher_id, items? (package_item ids; omitted = everything
     *                                      outstanding), collected_by?, collected_by_farmer_id?,
     *                                      client_reference?, agro_dealer_id?, channel?, notes?, gps_lat/lng?,
     *                                      verification_method, verification_ticket_id?, verification_score?,
     *                                      verification_finger?, verification_note?, verification_offline?
     */
    public function redeem(array $data, ?User $redeemedBy = null): HandOver
    {
        // A retry of a request whose answer was lost on the way back must come
        // back as that request, not hand the goods over again.
        $replay = $this->replayOf($data);
        if ($replay !== null) {
            return $replay;
        }

        $dealer = $this->resolveDealer($data, $redeemedBy);

        // Who is at the counter is checked BEFORE the transaction opens, not
        // inside it.
        //
        // That placement is deliberate and was a bug once: every refusal here
        // is audited, and an audit row written inside a transaction that then
        // rolls back on the refusal is a refusal nobody can see. "A run of
        // wrong-person tickets from one account" is exactly the pattern the
        // log exists to make visible, so it must outlive the refusal.
        //
        // Nothing here needs the row lock. The ticket is single-use by a
        // conditional update when it is spent, and the policy, the permission
        // and the reason are properties of the request rather than of the
        // voucher's current state.
        // A member of a shared number is served only once their partner was
        // checked with them, when the office requires it. Before the
        // member's own check, so a refused pair spends no ticket.
        $this->pairs->assertCovered(
            Voucher::query()->findOrFail($data['voucher_id']),
            $data['pair_pass_id'] ?? null,
            $redeemedBy,
        );

        $verified = $this->verify($data, $redeemedBy);

        // The member's PIN, also before the transaction and for the same
        // reason: a wrong PIN is counted and audited, and the count must
        // survive the refusal it causes.
        $data['pin_verified'] = $this->checkPin($data, $redeemedBy);

        try {
            /** @var Collection<int, Redemption> $rows */
            $rows = DB::transaction(fn (): Collection => $this->handOver($data, $dealer, $redeemedBy, $verified));
        } catch (UniqueConstraintViolationException $e) {
            // Two requests for the same hand-over raced past the checks above.
            // Either it is the same client retrying — return the original — or
            // it is the same bag twice, which the row lock should have caught
            // but the index is the last word on.
            $replay = $this->replayOf($data);
            if ($replay !== null) {
                return $replay;
            }

            throw ValidationException::withMessages([
                'items' => 'One of these inputs was collected a moment ago. Look the voucher up again.',
            ]);
        }

        $result = $this->result($rows);

        // Fired after commit, and outside the lock: this alert is the
        // beneficiary's only chance to notice a redemption they did not
        // authorise, so it must reflect a redemption that actually happened —
        // and it must not hold the row lock open while a carrier is slow. One
        // message per request, naming every input in it: a farmer collecting
        // three bags should not get three texts.
        if ($result->completesVoucher()) {
            $this->notifier->voucherRedeemed($result);
        } else {
            $this->notifier->voucherPartiallyRedeemed($result);
        }

        return $result;
    }

    /**
     * Check the verification claim, outside the transaction.
     *
     * Skipped when the voucher is not open: a dealer whose beneficiary is
     * holding a cancelled voucher needs to hear that, not a complaint about
     * their fingerprint. The locked path refuses it a moment later with the
     * reason that actually matters, and no ticket is spent in the meantime.
     *
     * @param  array<string, mixed>  $data
     */
    private function verify(array $data, ?User $redeemedBy): ?VerifiedBy
    {
        /** @var Voucher $voucher */
        $voucher = Voucher::query()->with('farmer')->findOrFail($data['voucher_id']);

        if (! $voucher->isOpen()) {
            return null;
        }

        [, $collector] = $this->resolveCollector($data, $voucher);

        return $this->verification->check($data, $voucher, $collector, $redeemedBy);
    }

    /**
     * Check the PIN when one was typed, or when the programme requires one.
     * Returns whether a PIN was checked and matched.
     *
     * @param  array<string, mixed>  $data
     */
    private function checkPin(array $data, ?User $redeemedBy): bool
    {
        $pin = $data['pin'] ?? null;
        $required = app(SettingsService::class)->pinRequired();

        if (($pin === null || $pin === '') && ! $required) {
            return false;
        }

        /** @var Voucher $voucher */
        $voucher = Voucher::query()->findOrFail($data['voucher_id']);

        if (! $voucher->isOpen()) {
            return false;
        }

        app(VoucherPinService::class)->verify($voucher, $pin, $redeemedBy);

        return true;
    }

    /**
     * The inputs still owed on a voucher, in package order.
     *
     * @return Collection<int, PackageItem>
     */
    public function outstandingItems(Voucher $voucher): Collection
    {
        $collected = $voucher->redemptions()->pluck('package_item_id')->all();

        return $voucher->package->items
            ->reject(fn (PackageItem $item): bool => in_array($item->id, $collected, true))
            ->values();
    }

    /**
     * Everything inside the row lock. Returns the rows written, one per
     * input; throws a ValidationException that names the field and the
     * reason otherwise.
     *
     * @param  array<string, mixed>  $data
     * @param  VerifiedBy|null  $verified  settled before the lock; null only when the voucher was
     *                                     already closed, which the status check below refuses
     * @return Collection<int, Redemption>
     */
    private function handOver(array $data, AgroDealer $dealer, ?User $redeemedBy, ?VerifiedBy $verified): Collection
    {
        /** @var Voucher $voucher */
        $voucher = Voucher::query()
            ->with(['package.items', 'farmer'])
            ->lockForUpdate()
            ->findOrFail($data['voucher_id']);

        if (! $voucher->isOpen()) {
            throw ValidationException::withMessages([
                'voucher_id' => match ($voucher->status) {
                    Voucher::STATUS_REDEEMED => 'This voucher has already been fully redeemed.',
                    Voucher::STATUS_CANCELLED => 'This voucher was cancelled and cannot be redeemed.',
                    Voucher::STATUS_EXPIRED => 'This voucher has expired.',
                    default => 'Only ISSUED vouchers can be redeemed (current status: '.$voucher->status.').',
                },
            ]);
        }

        $package = $voucher->package;
        $collected = $voucher->redemptions()->with('agroDealer')->get()->keyBy('package_item_id');
        $outstanding = $package->items->reject(fn (PackageItem $i): bool => $collected->has($i->id))->values();

        $requested = $this->requestedItems($data, $package->items, $collected, $outstanding);

        if (! $package->allows_partial_redemption && $requested->count() !== $outstanding->count()) {
            throw ValidationException::withMessages([
                'items' => 'This package must be collected in full: '.$this->describe($outstanding).'.',
            ]);
        }

        [$collectedBy, $collector] = $this->resolveCollector($data, $voucher);

        // Verified before the lock was taken; see [verify]. A null means the
        // voucher was closed when we looked, and the status check above has
        // already refused — so reaching here with one is a bug, not a hand-over
        // to wave through.
        if ($verified === null) {
            throw ValidationException::withMessages([
                'voucher_id' => 'This voucher changed state while it was being redeemed. Look it up again.',
            ]);
        }

        $completes = $requested->count() === $outstanding->count();
        $now = now();
        $last = $requested->count() - 1;

        // One row per input, in package order. Only the last row of the
        // completing request carries `completes_voucher`, so that flag counts
        // vouchers completed, not bags in the final visit.
        // The company the inputs are given out for. A point that sells for
        // one agro-dealer only says which; a shared point, or one not yet
        // linked, leaves it empty rather than guess.
        $supplierIds = $dealer->suppliers()->pluck('suppliers.id');
        $supplierId = $supplierIds->count() === 1 ? $supplierIds->first() : null;

        $rows = $requested->map(fn (PackageItem $item, int $i): Redemption => Redemption::create([
            'voucher_id' => $voucher->id,
            'package_item_id' => $item->id,
            'input_name' => $item->input_name,
            'unit' => $item->unit,
            'quantity' => $item->quantity,
            'agro_dealer_id' => $dealer->id,
            'supplier_id' => $supplierId,
            'redeemed_by_user_id' => $redeemedBy?->getKey(),
            'collected_by' => $collectedBy,
            'collected_by_farmer_id' => $collector?->id,
            // Copied onto every row rather than held once per request: a row
            // is the unit somebody audits, and a row that cannot say how its
            // collector was verified is not auditable.
            ...$verified->attributes(),
            'completes_voucher' => $completes && $i === $last,
            'pin_verified' => (bool) ($data['pin_verified'] ?? false),
            'client_reference' => $data['client_reference'] ?? null,
            'channel' => $data['channel'] ?? 'WEB',
            'gps_lat' => $data['gps_lat'] ?? null,
            'gps_lng' => $data['gps_lng'] ?? null,
            'notes' => $data['notes'] ?? null,
            'redeemed_at' => $now,
        ]));

        if ($completes) {
            $voucher->status = Voucher::STATUS_REDEEMED;
            $voucher->redeemed_at = $now;
        } else {
            $voucher->status = Voucher::STATUS_PARTIALLY_REDEEMED;
        }
        $voucher->save();

        // Spent only now that the rows exist. A fingerprint check is single
        // use, but burning it on a request that then failed would send the
        // beneficiary back to the scanner for a hand-over that never happened.
        $this->verification->consume($verified, $voucher);

        return $rows;
    }

    /**
     * Which package items this visit hands over.
     *
     * Omitted means everything still outstanding — the common case, and the
     * only case for a package that does not allow partial redemption. Named
     * items must belong to the package and must not have been collected
     * before; the refusal for the latter says where and when they were, since
     * "already collected" alone sends a dealer arguing with a farmer who is
     * holding an empty voucher.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, PackageItem>  $packageItems
     * @param  Collection<string, Redemption>  $collected  keyed by package_item_id
     * @param  Collection<int, PackageItem>  $outstanding
     * @return Collection<int, PackageItem>
     */
    private function requestedItems(array $data, Collection $packageItems, Collection $collected, Collection $outstanding): Collection
    {
        if ($outstanding->isEmpty()) {
            // Cannot normally happen — a voucher with nothing outstanding is
            // REDEEMED — but a package edited under a live voucher could get
            // here, and "nothing to collect" is the honest answer.
            throw ValidationException::withMessages([
                'items' => 'Every input on this voucher has already been collected.',
            ]);
        }

        $ids = $data['items'] ?? null;
        if ($ids === null || $ids === []) {
            return $outstanding;
        }

        $byId = $packageItems->keyBy('id');
        $requested = collect();

        foreach (array_unique($ids) as $id) {
            $item = $byId->get($id);
            if ($item === null) {
                throw ValidationException::withMessages([
                    'items' => 'One of the selected inputs is not part of this voucher\'s package.',
                ]);
            }

            if ($collected->has($id)) {
                $earlier = $collected->get($id);
                throw ValidationException::withMessages([
                    'items' => sprintf(
                        '%s was already collected on %s at %s.',
                        $this->label($item),
                        $earlier?->redeemed_at?->format('d/m/Y') ?? 'an earlier visit',
                        $earlier?->agroDealer?->shop_name ?? 'another shop',
                    ),
                ]);
            }

            $requested->push($item);
        }

        // Keep package order so the slip and the SMS read the way the package
        // was configured, whatever order the checkboxes were ticked in.
        return $packageItems->filter(fn (PackageItem $i): bool => $requested->contains('id', $i->id))->values();
    }

    /**
     * Who is physically collecting, and — when it is a group leader — who.
     *
     * A leader may only collect for a member of their own group, must hold an
     * office there, and must be a validated beneficiary themselves. Each of
     * those is a separate refusal, because each is a different thing for the
     * dealer to check with the person in front of them.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: ?Farmer}
     */
    private function resolveCollector(array $data, Voucher $voucher): array
    {
        $collectedBy = $data['collected_by'] ?? Redemption::COLLECTED_BY_FARMER;

        if ($collectedBy === Redemption::COLLECTED_BY_FARMER) {
            return [$collectedBy, null];
        }

        $leaderId = $data['collected_by_farmer_id'] ?? null;
        if (! $leaderId) {
            throw ValidationException::withMessages([
                'collected_by_farmer_id' => 'Say which group leader is collecting.',
            ]);
        }

        /** @var ?Farmer $leader */
        $leader = Farmer::query()->find($leaderId);
        if ($leader === null) {
            throw ValidationException::withMessages([
                'collected_by_farmer_id' => 'That group leader could not be found.',
            ]);
        }

        if ($leader->id === $voucher->farmer_id) {
            throw ValidationException::withMessages([
                'collected_by_farmer_id' => 'This is the beneficiary themselves — record the collection as by the farmer.',
            ]);
        }

        if ($leader->group_id !== $voucher->group_id) {
            throw ValidationException::withMessages([
                'collected_by_farmer_id' => sprintf(
                    '%s is not in %s\'s group and cannot collect for them.',
                    $leader->full_name,
                    $voucher->farmer?->full_name ?? 'this farmer',
                ),
            ]);
        }

        if ($leader->office_role === null) {
            throw ValidationException::withMessages([
                'collected_by_farmer_id' => $leader->full_name.' is a member of the group but holds no office. '
                    .'Only the chairperson, secretary or treasurer may collect for a member.',
            ]);
        }

        if ($leader->validation_status !== 'VALIDATED') {
            throw ValidationException::withMessages([
                'collected_by_farmer_id' => $leader->full_name.' has not been validated and cannot collect for a member.',
            ]);
        }

        return [$collectedBy, $leader];
    }

    /**
     * The rows an earlier request with this `client_reference` wrote against
     * this voucher, or null if there are none. The reference is scoped to the
     * voucher: it is a retry key, not a global id.
     *
     * @param  array<string, mixed>  $data
     */
    private function replayOf(array $data): ?HandOver
    {
        $reference = $data['client_reference'] ?? null;
        if ($reference === null || $reference === '') {
            return null;
        }

        $rows = Redemption::query()
            ->where('voucher_id', $data['voucher_id'])
            ->where('client_reference', $reference)
            ->orderBy('id')
            ->get();

        return $rows->isEmpty() ? null : $this->result($rows, replayed: true);
    }

    /**
     * @param  Collection<int, Redemption>  $rows
     */
    private function result(Collection $rows, bool $replayed = false): HandOver
    {
        $rows->load(['voucher.farmer', 'voucher.package.items', 'agroDealer', 'redeemedBy', 'collector']);

        /** @var Voucher $voucher */
        $voucher = $rows->first()->voucher;

        return new HandOver($voucher, $rows->values(), $this->outstandingItems($voucher), $replayed);
    }

    /**
     * @param  Collection<int, PackageItem>  $items
     */
    private function describe(Collection $items): string
    {
        return $items->map(fn (PackageItem $i): string => $this->label($i))->join(', ');
    }

    private function label(PackageItem $item): string
    {
        $qty = rtrim(rtrim(number_format($item->quantity, 2, '.', ''), '0'), '.');

        return trim($item->input_name.' '.$qty.($item->unit ?? ''));
    }

    /**
     * Resolve the dealer: explicit `agro_dealer_id` wins; otherwise infer from
     * the authenticated user's linked dealer profile. Required either way.
     *
     * When neither is available we audit a `redemption.failed` event so an
     * investigator can spot users who keep attempting to redeem from an
     * unlinked account — usually a setup oversight by the admin who created
     * the user but forgot to link them in the Agro-dealers form.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveDealer(array $data, ?User $user): AgroDealer
    {
        $chosen = $data['agro_dealer_id'] ?? null;
        $own = $user !== null
            ? AgroDealer::query()->where('user_id', $user->getKey())->first()
            : null;

        if (! empty($chosen)) {
            // Naming a shop is for system work (no user) and for people
            // allowed to redeem at any shop, such as the system admin
            // (PMU, November 2026). A dealer only ever redeems as their own
            // shop: without this, any dealer could book a hand-over to
            // another shop.
            $ownShop = $own !== null && $own->getKey() === $chosen;
            if ($user !== null && ! $ownShop && ! $user->can(self::ANY_SHOP_PERMISSION)) {
                throw ValidationException::withMessages([
                    'agro_dealer_id' => 'You can only redeem at your own shop.',
                ]);
            }

            /** @var AgroDealer $dealer */
            $dealer = AgroDealer::query()->findOrFail($chosen);

            return $dealer;
        }

        if ($own !== null) {
            return $own;
        }

        Auditor::log(
            action: 'redemption.failed',
            subject: null,
            meta: [
                'reason' => 'unlinked_dealer',
                'error' => self::UNLINKED_DEALER_MESSAGE,
                'voucher_id' => $data['voucher_id'] ?? null,
            ],
            actor: $user,
            outcome: AuditEvent::OUTCOME_FAILURE,
        );

        throw ValidationException::withMessages([
            'agro_dealer_id' => self::UNLINKED_DEALER_MESSAGE,
        ]);
    }
}
