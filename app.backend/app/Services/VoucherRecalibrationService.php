<?php

namespace App\Services;

use App\Enums\VoucherCodeFormat;
use App\Models\RosterEntry;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherCodeHistory;
use App\Models\VoucherRecalibration;
use App\Support\Tenancy\Tenancy;
use App\Support\VoucherFingerprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Renumber vouchers when the programme changes its mind about the format.
 *
 * ## Why this is the most dangerous code in the system
 *
 * A voucher number is not a database value. It is a thing written on paper in
 * a village, read aloud down a phone, and copied into a dealer's notebook.
 * Changing it in the database changes none of those copies.
 *
 * So this service works to three rules, and none of them is negotiable:
 *
 * 1. **Every retired code stays resolvable, for ever.** A beneficiary holding
 *    an old number is served, not turned away. [VoucherLookupService] is what
 *    honours this, and this service is what feeds it.
 * 2. **Dry run first.** [plan] changes nothing and reports exactly what
 *    [apply] would do, including what it would refuse to do. Nobody renumbers
 *    a district on a hunch.
 * 3. **Say who needs telling.** A number that never left the database costs
 *    nothing to change. One already on a printed sheet or in a sent SMS has to
 *    be chased, and the run is not finished until somebody has chased it.
 *
 * ## What it will not touch
 *
 * **Redeemed vouchers.** The number is part of a completed transaction — it
 * is in the redemption record, in the dealer's reconciliation, and quite
 * possibly in a government report. Renumbering it would rewrite history to no
 * purpose: nobody is going to present that voucher again.
 *
 * **Cancelled vouchers.** Nothing will ever be collected against them, so
 * there is nothing to fix.
 *
 * Both are reported as skipped rather than silently passed over.
 */
class VoucherRecalibrationService
{
    /** Statuses a renumbering leaves alone. See the class note. */
    private const UNTOUCHABLE = ['REDEEMED', 'CANCELLED', 'EXPIRED'];

    public function __construct(
        private readonly VoucherNumberService $numbers,
        private readonly SettingsService $settings,
    ) {}

    /**
     * What a renumbering would do. Changes nothing.
     *
     * Records the plan as a DRY_RUN row so the review somebody did is evidence
     * for the change they then approved.
     */
    public function plan(
        VoucherCodeFormat $to,
        ?string $foCode = null,
        ?User $actor = null,
        ?string $note = null,
    ): VoucherRecalibration {
        return $this->run($to, $foCode, $actor, $note, dryRun: true);
    }

    /**
     * Do it.
     *
     * One transaction. A half-renumbered programme is the one state worse than
     * either format: some sheets right, some wrong, and no way to tell which
     * without checking every line.
     */
    public function apply(
        VoucherCodeFormat $to,
        ?string $foCode = null,
        ?User $actor = null,
        ?string $note = null,
    ): VoucherRecalibration {
        return DB::transaction(
            fn () => $this->run($to, $foCode, $actor, $note, dryRun: false)
        );
    }

    /* ─────────────────────────── the work ─────────────────────────────── */

    private function run(
        VoucherCodeFormat $to,
        ?string $foCode,
        ?User $actor,
        ?string $note,
        bool $dryRun,
    ): VoucherRecalibration {
        $from = $this->settings->voucherCodeFormat();
        $problems = [];

        // Opened before any work, not after it, because every retired code
        // written below has to point back at this row. Creating it last left
        // voucher_code_history with a null link, which made the reprint report
        // empty — a count of people to chase and no list of who they are.
        $record = VoucherRecalibration::query()->create([
            'mode' => $dryRun
                ? VoucherRecalibration::MODE_DRY_RUN
                : VoucherRecalibration::MODE_APPLIED,
            'from_format' => $from,
            'to_format' => $to,
            'scope_fo_code' => $foCode,
            'note' => $note,
            'performed_by_id' => $actor?->getKey(),
        ]);

        $runId = (string) $record->getKey();

        // Step one: make sure the numbers exist to renumber *into*. Moving to
        // sequential with an unnumbered roster would renumber every voucher to
        // a fallback random code, which is the opposite of what was asked for.
        $rosterNumbered = 0;

        if ($to->canPreGenerate()) {
            foreach ($this->fosInScope($foCode) as $fo) {
                $result = $this->numbers->generateForFo($fo, $dryRun, $runId, $actor);
                $rosterNumbered += $result['numbered'];
                $problems = array_merge($problems, $result['problems']);
            }
        }

        // Step two: the vouchers themselves.
        $vouchers = $this->vouchersInScope($foCode);
        $examined = 0;
        $renumbered = 0;
        $reprints = 0;

        foreach ($vouchers as $voucher) {
            $examined++;

            if (in_array($voucher->status, self::UNTOUCHABLE, true)) {
                $problems[] = "Left {$voucher->voucher_code} alone: it is {$voucher->status}.";

                continue;
            }

            $next = $this->codeFor($voucher, $to);

            if ($next === null) {
                $problems[] = "Could not find a new number for {$voucher->voucher_code}.";

                continue;
            }

            if ($next === $voucher->voucher_code) {
                // Already in the target format with the right number. Nothing
                // to do, and nothing to tell anybody about.
                continue;
            }

            $communicated = $this->wasCommunicated($voucher);

            if ($communicated) {
                $reprints++;
            }

            if (! $dryRun) {
                $this->renumber($voucher, $next, $to, $communicated, $record, $actor);
            }

            $renumbered++;
        }

        $record->update([
            'vouchers_examined' => $examined,
            'vouchers_renumbered' => $renumbered,
            'roster_lines_numbered' => $rosterNumbered,
            'reprints_needed' => $reprints,
            // Capped. A run that refuses ten thousand vouchers has one
            // problem, not ten thousand, and a json column is not a log.
            'problems' => array_slice($problems, 0, 200),
        ]);

        if (! $dryRun) {
            // The format setting moves only once the renumbering has
            // succeeded. Flipping it first would leave new allocations in the
            // target format while the existing ones were still being
            // converted — and if the transaction then rolled back, the setting
            // would survive the rollback it caused.
            $this->settings->setVoucherCodeFormat(
                $to,
                $actor,
                "Recalibration {$record->getKey()}",
            );

            Auditor::log(
                'voucher.recalibrated',
                $record,
                [
                    'from' => $from->value,
                    'to' => $to->value,
                    'scope_fo_code' => $foCode,
                    'vouchers_renumbered' => $renumbered,
                    'reprints_needed' => $reprints,
                    'roster_lines_numbered' => $rosterNumbered,
                ],
                $actor,
                module: 'vouchers',
            );
        }

        return $record;
    }

    /**
     * Swap one voucher's number, keeping the old one resolvable.
     *
     * Order matters: the old code is filed in history **before** the new one
     * is written. If it were the other way round and the write failed, the old
     * number would be gone from both places and the beneficiary holding it
     * would be unservable.
     */
    private function renumber(
        Voucher $voucher,
        string $next,
        VoucherCodeFormat $to,
        bool $communicated,
        VoucherRecalibration $run,
        ?User $actor,
    ): void {
        $previous = $voucher->voucher_code;

        VoucherCodeHistory::query()->create([
            'voucher_id' => $voucher->getKey(),
            'code' => $previous,
            'format' => $voucher->voucher_code_format,
            'was_communicated' => $communicated,
            'retired_at' => now(),
            // The link the reprint report walks. Without it this row is an
            // orphan and nobody can be told their number changed.
            'recalibration_id' => $run->getKey(),
            'retired_by_id' => $actor?->getKey(),
        ]);

        $voucher->voucher_code = $next;
        $voucher->voucher_number = VoucherCodeFormat::numberFor($next);
        $voucher->voucher_code_format = $to;
        $voucher->code_from_roster = $to->canPreGenerate();
        $voucher->save();

        // The QR payload carries the code inside a sealed claim set, so a
        // renumbered voucher with its old seal would fail its own integrity
        // check at the counter. Re-sealing is not optional.
        $voucher->load(['farmer', 'package.items', 'season']);
        $voucher->qr_payload = VoucherFingerprint::seal($voucher);
        $voucher->save();

        Auditor::log(
            'voucher.renumbered',
            $voucher,
            [
                'from' => $previous,
                'to' => $next,
                'format' => $to->value,
                'was_communicated' => $communicated,
                'run_id' => $run->getKey(),
            ],
            $actor,
            module: 'vouchers',
        );
    }

    /**
     * The number this voucher should carry in the target format.
     */
    private function codeFor(Voucher $voucher, VoucherCodeFormat $to): ?string
    {
        if ($to === VoucherCodeFormat::RANDOM) {
            return $this->numbers->drawRandomCode();
        }

        // Sequential: the number already reserved on this beneficiary's roster
        // line. Not a freshly invented sequence — a number nobody printed
        // looks identical to one somebody did, and the two must never be
        // confusable.
        $reserved = RosterEntry::query()
            ->where('farmer_id', $voucher->farmer_id)
            ->whereNotNull('voucher_code')
            ->value('voucher_code');

        if ($reserved === null) {
            return null;
        }

        // Free, or already this voucher's own (a re-run of the same
        // recalibration).
        return $this->numbers->isCodeFree($reserved) || $reserved === $voucher->voucher_code
            ? $reserved
            : null;
    }

    /**
     * Whether this voucher's current number has already reached anybody.
     *
     * Two ways it could have: an SMS the outbox actually sent, or a printed
     * sheet. Printing is Phase 4 and has no table yet, so for now this is the
     * SMS signal plus a conservative assumption about sequential codes —
     * those exist precisely so they can be printed, so a sequential code that
     * has been issued is treated as having left the building.
     *
     * Conservative on purpose. Over-reporting a reprint wastes paper;
     * under-reporting one leaves somebody holding a dead number.
     */
    private function wasCommunicated(Voucher $voucher): bool
    {
        if ($voucher->voucher_code_format?->canPreGenerate()) {
            return true;
        }

        // Anything that is not a clear failure counts as having gone out,
        // PENDING included. `sms_logs.status` is whatever the gateway said,
        // not an enum, so the only values that can be trusted are the two
        // prefixes this codebase writes itself (see BaseSmsGateway). Matching
        // on a allow-list of success words would quietly miss every gateway
        // that spells it differently, and missing one leaves a beneficiary
        // holding a number nobody will reissue.
        return Tenancy::table('sms_logs')
            ->where('voucher_id', $voucher->getKey())
            ->where('status', 'not like', 'ERROR:%')
            ->where('status', 'not like', 'FAILED:%')
            ->exists();
    }

    /**
     * @return Collection<int, Voucher>
     */
    private function vouchersInScope(?string $foCode)
    {
        return Voucher::query()
            ->when($foCode !== null, function ($query) use ($foCode) {
                // Scoped through the roster rather than the group, because the
                // FO code is PMU's and the group may not carry it.
                $query->whereIn(
                    'farmer_id',
                    RosterEntry::query()
                        ->forFo($foCode)
                        ->whereNotNull('farmer_id')
                        ->select('farmer_id')
                );
            })
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @return list<string>
     */
    private function fosInScope(?string $foCode): array
    {
        if ($foCode !== null) {
            return [$foCode];
        }

        return RosterEntry::query()
            ->whereNotNull('source_fo_code')
            ->distinct()
            ->orderBy('source_fo_code')
            ->pluck('source_fo_code')
            ->all();
    }

    /**
     * Who is holding a number that is no longer theirs, grouped so somebody
     * can act on it.
     *
     * This is the report the run exists to produce. Without it, "412 reprints
     * needed" is a number nobody can do anything with.
     *
     * @return list<array{fo_code: string|null, fo_name: string|null, beneficiaries: int, codes: list<array{farmer_name: string|null, farmer_code: string|null, old_code: string, new_code: string}>}>
     */
    public function reprintReport(VoucherRecalibration $run): array
    {
        $rows = VoucherCodeHistory::query()
            ->where('recalibration_id', $run->getKey())
            ->where('was_communicated', true)
            ->with(['voucher.farmer'])
            ->get();

        $byFo = [];

        foreach ($rows as $row) {
            $farmer = $row->voucher?->farmer;

            $roster = $farmer === null
                ? null
                : RosterEntry::query()->where('farmer_id', $farmer->getKey())->first();

            $key = $roster?->source_fo_code ?? '—';

            $byFo[$key] ??= [
                'fo_code' => $roster?->source_fo_code,
                'fo_name' => $roster?->source_fo_name,
                'beneficiaries' => 0,
                'codes' => [],
            ];

            $byFo[$key]['beneficiaries']++;
            $byFo[$key]['codes'][] = [
                'farmer_name' => $farmer?->full_name,
                'farmer_code' => $farmer?->farmer_code,
                'old_code' => $row->code,
                'new_code' => $row->voucher?->voucher_code ?? '',
            ];
        }

        ksort($byFo);

        return array_values($byFo);
    }
}
