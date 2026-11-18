<?php

namespace App\Services;

use App\Enums\VoucherCodeFormat;
use App\Models\Farmer;
use App\Models\RosterEntry;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherCodeHistory;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Str;

/**
 * Where a voucher number comes from.
 *
 * One place, for both formats, because the alternative is two pipelines that
 * drift apart and a renumbering that only understands one of them.
 *
 * ## The two formats
 *
 * **RANDOM** (`V-7K2M9QX4`) is drawn at allocation from the CSPRNG. The code
 * is its own password.
 *
 * **SEQUENTIAL** (`MZS014-0001`) is generated onto the roster line, ahead of
 * enrolment, so a per-FO sheet can be printed and handed out. When a voucher
 * is then allocated to a beneficiary who is bound to a numbered roster line,
 * it takes that number — which is the point: the number on the sheet and the
 * number in the database are the same number.
 *
 * ## What happens when sequential cannot deliver
 *
 * A beneficiary may be enrolled with no roster line at all, or bound to a line
 * PMU never gave a number to. Allocation must not fail for that reason — a
 * validated beneficiary standing in front of an officer is entitled whatever
 * the state of PMU's spreadsheet.
 *
 * So the fallback is a RANDOM code, and the voucher records that its format is
 * RANDOM. It is deliberately **not** a sequential number invented on the spot:
 * that would issue a number nobody printed, which looks identical to a number
 * somebody did print, and the two must never be confusable.
 *
 * ## Uniqueness
 *
 * Checked against live voucher codes **and** retired ones. A code that was
 * retired by a recalibration still resolves to its old voucher for ever, so
 * reissuing it to somebody else would make one code mean two people — which at
 * a counter means serving the wrong person with no way to notice.
 */
class VoucherNumberService
{
    /**
     * The alphabet a voucher code is drawn from: digits 2-9 and A-Z without
     * I or O.
     *
     * Every visually confusable pair is gone — no 0/O, no 1/I/l. That matters
     * more here than it looks: the code is read aloud down a phone line, copied
     * off an SMS onto a paper register, and typed at a counter by someone else.
     * A character that can be misread is a redemption that fails in front of a
     * farmer who travelled to get there.
     */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /**
     * Eight characters, up from six.
     *
     * Six characters over 36 symbols is ~2 billion codes, which sounds ample
     * until you notice the lookup endpoint returns a beneficiary's name, phone
     * and village: with a national issue live, a blind guess hits a real
     * voucher often enough to be worth an attacker's time. Eight over 32 is
     * ~1.1 trillion, which puts guessing out of reach; the endpoint is
     * throttled as well, because neither control should be the only one.
     *
     * Two extra characters cost four characters in the issue SMS (the code
     * appears twice) — well inside the segment it already occupies.
     *
     * None of this reasoning survives the SEQUENTIAL format, which is the
     * point of the warning on [\App\Enums\VoucherCodeFormat]: `MZS014-0001`
     * is trivially guessable and only a second factor at the counter makes it
     * safe.
     */
    private const CODE_LENGTH = 8;

    /** How many times to redraw before admitting something is wrong. */
    private const MAX_DRAWS = 50;

    public function __construct(private readonly SettingsService $settings) {}

    /* ─────────────────────────── allocation ───────────────────────────── */

    /**
     * The number a voucher being allocated to [$farmer] should carry.
     *
     * @return array{code: string, format: VoucherCodeFormat, from_roster: bool}
     */
    public function forAllocation(Farmer $farmer): array
    {
        $format = $this->settings->voucherCodeFormat();

        if ($format->canPreGenerate()) {
            $reserved = $this->reservedCodeFor($farmer);

            if ($reserved !== null) {
                return [
                    'code' => $reserved,
                    // What the line was numbered as, not the setting today:
                    // a PMU serial stays a PMU serial if the toggle moves.
                    'format' => $this->formatOf($reserved),
                    'from_roster' => true,
                ];
            }
        }

        // Either the programme is on random codes, or this beneficiary has no
        // printed number waiting for them. See the class note on why the
        // fallback is random rather than an invented sequence.
        return [
            'code' => $this->drawRandomCode(),
            'format' => VoucherCodeFormat::RANDOM,
            'from_roster' => false,
        ];
    }

    /**
     * The pre-generated number waiting on this beneficiary's roster line, if
     * there is one and nothing has used it yet.
     */
    private function reservedCodeFor(Farmer $farmer): ?string
    {
        $code = RosterEntry::query()
            ->where('farmer_id', $farmer->getKey())
            ->whereNotNull('voucher_code')
            ->value('voucher_code');

        if ($code === null) {
            return null;
        }

        // The roster line's number may already be on a voucher — a second
        // package for the same beneficiary, or a re-run. One printed number
        // cannot cover two vouchers, so the second one draws instead.
        return $this->isCodeFree($code) ? $code : null;
    }

    private function formatOf(string $code): VoucherCodeFormat
    {
        return RosterEntry::query()->where('voucher_code', $code)->value('voucher_code_format')
            ?? VoucherCodeFormat::SEQUENTIAL;
    }

    /* ─────────────────────────── generation ───────────────────────────── */

    /**
     * Put sequential numbers onto a farmer organisation's roster lines.
     *
     * Ordered by PMU's own serial, then the row it came from. That ordering is
     * the contract with the printed sheet: the same input file must always
     * produce the same numbers, or a reprint would silently renumber everybody.
     *
     * Lines that already carry a number are left alone. Running this again
     * after PMU sends more lines for the same FO extends the sequence rather
     * than starting over.
     *
     * @return array{fo_code: string, numbered: int, skipped: int, first: string|null, last: string|null, problems: list<string>}
     */
    public function generateForFo(
        string $foCode,
        bool $dryRun = true,
        ?string $runId = null,
        ?User $actor = null,
    ): array {
        $runId ??= (string) Str::uuid7();

        if ($this->settings->voucherCodeFormat() === VoucherCodeFormat::PROVIDED) {
            return $this->takeProvidedForFo($foCode, $dryRun, $runId, $actor);
        }

        $problems = [];

        $lines = RosterEntry::query()
            ->forFo($foCode)
            ->unnumbered()
            ->orderByRaw('source_serial is null, source_serial')
            ->orderBy('source_row')
            ->get();

        $next = $this->nextSequenceFor($foCode);
        $numbered = 0;
        $skipped = 0;
        $first = null;
        $last = null;

        foreach ($lines as $line) {
            // Walk forward until a free position is found for THIS line.
            //
            // The position is skipped, never the person. An earlier version
            // moved on to the next roster line when a number turned out to be
            // taken, which quietly left that beneficiary off the printed sheet
            // while numbering everybody after them — the kind of gap nobody
            // notices until somebody turns up at a counter with no number.
            $code = null;
            $exhausted = false;

            while (true) {
                $candidate = $this->buildSequentialCode($foCode, $next);

                if ($candidate === null) {
                    // Out of room at the configured width. Refusing is the
                    // only safe answer: widening silently would produce a
                    // sheet whose numbers do not line up with the ones
                    // already printed, and wrapping would produce two of the
                    // same number.
                    $problems[] = "Ran out of sequence numbers for $foCode at ".
                        config('vouchers.sequence_padding').' digits.';
                    $exhausted = true;
                    break;
                }

                if ($this->isCodeFree($candidate)) {
                    $code = $candidate;
                    break;
                }

                // Somebody already holds this exact string — a code typed in
                // by hand, an older numbering scheme, or a number this
                // programme retired and must never reissue.
                $problems[] = "Skipped $candidate: that number is already in use.";
                $skipped++;
                $next++;
            }

            if ($exhausted) {
                break;
            }

            if (! $dryRun) {
                $line->update([
                    'voucher_code' => $code,
                    'voucher_number' => $code,
                    'voucher_code_format' => VoucherCodeFormat::SEQUENTIAL,
                    'voucher_code_sequence' => $next,
                    'voucher_code_generated_at' => now(),
                    'voucher_code_run_id' => $runId,
                ]);
            }

            $first ??= $code;
            $last = $code;
            $next++;
            $numbered++;
        }

        if (! $dryRun && $numbered > 0) {
            // The numbers themselves are on the rows; what the audit records
            // is that an FO was numbered, by whom, and how many. Logging a
            // thousand codes would make the audit table the sheet.
            Auditor::log(
                'roster.numbers_generated',
                null,
                [
                    'fo_code' => $foCode,
                    'numbered' => $numbered,
                    'skipped' => $skipped,
                    'first' => $first,
                    'last' => $last,
                    'run_id' => $runId,
                ],
                $actor,
                module: 'vouchers',
            );
        }

        return [
            'fo_code' => $foCode,
            'numbered' => $numbered,
            'skipped' => $skipped,
            'first' => $first,
            'last' => $last,
            'problems' => $problems,
        ];
    }

    /**
     * The lever that stops generation: use the serial PMU's list already
     * carries.
     *
     * Each line's number is its `source_serial`, copied as it is; the two
     * members who share it get codes `serial/1` and `serial/2`, in the order
     * of the file. A line with no serial is reported and left unnumbered;
     * nothing is invented for it.
     *
     * @return array{fo_code: string, numbered: int, skipped: int, first: string|null, last: string|null, problems: list<string>}
     */
    private function takeProvidedForFo(string $foCode, bool $dryRun, string $runId, ?User $actor): array
    {
        $problems = [];
        $numbered = 0;
        $skipped = 0;
        $first = null;
        $last = null;

        $lines = RosterEntry::query()
            ->forFo($foCode)
            ->unnumbered()
            ->orderByRaw('source_serial is null, source_serial')
            ->orderBy('source_row')
            ->get();

        foreach ($lines as $line) {
            $serial = strtoupper(trim((string) $line->source_serial));

            if ($serial === '') {
                $problems[] = "Row {$line->source_row} has no serial on PMU's list, so it has no number.";
                $skipped++;

                continue;
            }

            // Its place in the pair: after every line of the same serial that
            // is already numbered, or numbered earlier in this run.
            $place = RosterEntry::query()->where('voucher_number', $serial)->count() + 1;
            if ($dryRun) {
                $place += $lines->takeUntil(fn (RosterEntry $l) => $l->is($line))
                    ->filter(fn (RosterEntry $l) => strtoupper(trim((string) $l->source_serial)) === $serial)
                    ->count();
            }

            $code = $serial.'/'.$place;

            if (! $this->isCodeFree($code)) {
                $problems[] = "Skipped $code: that code is already in use.";
                $skipped++;

                continue;
            }

            if (! $dryRun) {
                $line->update([
                    'voucher_code' => $code,
                    'voucher_number' => $serial,
                    'voucher_code_format' => VoucherCodeFormat::PROVIDED,
                    'voucher_code_sequence' => null,
                    'voucher_code_generated_at' => now(),
                    'voucher_code_run_id' => $runId,
                ]);
            }

            $first ??= $serial;
            $last = $serial;
            $numbered++;
        }

        if (! $dryRun && $numbered > 0) {
            Auditor::log(
                'roster.numbers_taken_from_serial',
                null,
                [
                    'fo_code' => $foCode,
                    'numbered' => $numbered,
                    'skipped' => $skipped,
                    'first' => $first,
                    'last' => $last,
                    'run_id' => $runId,
                ],
                $actor,
                module: 'vouchers',
            );
        }

        return [
            'fo_code' => $foCode,
            'numbered' => $numbered,
            'skipped' => $skipped,
            'first' => $first,
            'last' => $last,
            'problems' => $problems,
        ];
    }

    /**
     * Every FO on the roster that has at least one unnumbered line.
     *
     * @return list<string>
     */
    public function fosAwaitingNumbers(): array
    {
        return RosterEntry::query()
            ->unnumbered()
            ->whereNotNull('source_fo_code')
            ->distinct()
            ->orderBy('source_fo_code')
            ->pluck('source_fo_code')
            ->all();
    }

    /**
     * The next free position in an FO's sequence.
     *
     * Taken from the highest number already issued rather than from a count,
     * so a deleted or skipped line never causes a reused number.
     */
    public function nextSequenceFor(string $foCode): int
    {
        $highest = RosterEntry::query()
            ->forFo($foCode)
            ->max('voucher_code_sequence');

        return ((int) $highest) + 1;
    }

    /**
     * `MZS014-0001`, or null when the sequence no longer fits the width.
     */
    public function buildSequentialCode(string $foCode, int $sequence): ?string
    {
        $padding = max(1, (int) config('vouchers.sequence_padding', 4));

        if ($sequence < 1 || strlen((string) $sequence) > $padding) {
            return null;
        }

        $code = strtoupper(trim($foCode))
            .config('vouchers.sequence_separator', '-')
            .str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);

        // The column is 40 characters. An FO code long enough to overflow it
        // is a data problem, not something to truncate into a number that
        // might collide with another.
        return strlen($code) > 40 ? null : $code;
    }

    /* ─────────────────────────── uniqueness ───────────────────────────── */

    /**
     * Whether nothing — live, retired or reserved on a roster line — already
     * holds this exact code.
     */
    public function isCodeFree(string $code): bool
    {
        // A shared PMU number (BLK001-0001) is held by its members' codes
        // (BLK001-0001/1, /2); handing the bare number to somebody else as a
        // code would make one printed number mean three people.
        return ! Voucher::query()->where('voucher_code', $code)->exists()
            && ! Voucher::query()->where('voucher_number', $code)->exists()
            && ! VoucherCodeHistory::query()->where('code', $code)->exists();
    }

    /**
     * A fresh `V-XXXXXXXX`.
     *
     * @throws \RuntimeException if the draw keeps colliding, which means
     *                           something is wrong with the alphabet or the
     *                           table rather than with luck
     */
    public function drawRandomCode(): string
    {
        for ($attempt = 0; $attempt < self::MAX_DRAWS; $attempt++) {
            $code = 'V-'.$this->randomBody();

            if ($this->isCodeFree($code)) {
                return $code;
            }
        }

        // Thirty characters to the power of eight is a lot of room. Fifty
        // collisions in a row is not bad luck, and carrying on would either
        // loop for ever or hand out a duplicate.
        throw new \RuntimeException(
            'Could not draw an unused voucher code after '.self::MAX_DRAWS.' attempts.'
        );
    }

    private function randomBody(): string
    {
        $max = strlen(self::CODE_ALPHABET) - 1;
        $body = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            // random_int, not Str::random: this is drawn from a custom
            // alphabet and it guards money, so it must come from the CSPRNG
            // explicitly rather than from whatever a helper happens to use
            // today.
            $body .= self::CODE_ALPHABET[random_int(0, $max)];
        }

        return $body;
    }

    /* ─────────────────────────── reporting ────────────────────────────── */

    /**
     * How numbering stands, for the console.
     *
     * @return array{format: string, format_label: string, guessable: bool, roster_total: int, roster_numbered: int, roster_unnumbered: int, fos_awaiting: int}
     */
    public function status(): array
    {
        $format = $this->settings->voucherCodeFormat();

        $counts = Tenancy::table('beneficiary_roster')
            ->selectRaw('count(*) as total')
            ->selectRaw('count(voucher_code) as numbered')
            ->first();

        $total = (int) ($counts->total ?? 0);
        $done = (int) ($counts->numbered ?? 0);

        return [
            'format' => $format->value,
            'format_label' => $format->label(),
            // Carried to the UI so the console can say plainly that this
            // format needs a second factor at the counter.
            'guessable' => $format->isGuessable(),
            'roster_total' => $total,
            'roster_numbered' => $done,
            'roster_unnumbered' => $total - $done,
            'fos_awaiting' => count($this->fosAwaitingNumbers()),
        ];
    }
}
