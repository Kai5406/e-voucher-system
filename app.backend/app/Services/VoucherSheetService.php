<?php

namespace App\Services;

use App\Models\RosterEntry;
use App\Models\User;
use App\Models\VoucherSheetPrint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * The printed per-FO voucher sheet.
 *
 * ## Why this exists at all
 *
 * The programme expects never to be given an SMS gateway, and decision makers
 * want voucher numbers generated before anybody is enrolled. Put together,
 * that means a beneficiary cannot be told their number by the system — so the
 * number has to travel on paper, one sheet per farmer organisation, handed to
 * the officer who works that FO.
 *
 * It is the backup channel, not a convenience. If it does not work, a
 * pre-generated number is a number nobody can learn.
 *
 * ## What the sheet is, and what it is not
 *
 * It is a register: PMU's own serial, the name, the national ID as PMU wrote
 * it, the voucher number, and a blank column for a signature. An officer can
 * work down it in a village with no signal.
 *
 * It is **not** an authorisation to collect anything. Phase 3 made that true
 * in code rather than in a document: a redemption must say how the collector
 * was checked, and the number alone is never one of the accepted answers. The
 * sheet says so on its own face, because the sheet is the thing that will be
 * read by somebody who was not in any of these conversations.
 *
 * ## Two things this service refuses to do
 *
 * **It will not print a sheet with no numbers on it.** Under the RANDOM format
 * codes are drawn at allocation, so roster lines carry nothing and the sheet
 * would be an official-looking document with an empty column — read in the
 * field as "this FO has no vouchers". The refusal names the fix.
 *
 * **It will not quietly drop a beneficiary.** Lines with no number are listed
 * in their own section rather than filtered out. The phase 2 bug worth not
 * repeating was exactly this shape: a numbering run that skipped a roster line
 * instead of a sequence position, leaving one person off the sheet with nothing
 * on screen to say so.
 */
class VoucherSheetService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Every FO that has roster lines, with how many of them carry a number and
     * when the FO was last printed.
     *
     * This is the index the console lists. Ordered by FO code because that is
     * how PMU's file is ordered and how an officer asks for a sheet.
     *
     * @return list<array<string, mixed>>
     */
    public function index(): array
    {
        $rows = RosterEntry::query()
            ->whereNotNull('source_fo_code')
            ->select('source_fo_code')
            ->selectRaw('COUNT(*) as lines_total')
            ->selectRaw('COUNT(voucher_code) as lines_numbered')
            ->selectRaw('MIN(source_fo_name) as fo_name')
            ->groupBy('source_fo_code')
            ->orderBy('source_fo_code')
            ->get();

        // One grouped query for the print history rather than one per FO.
        $prints = VoucherSheetPrint::query()
            ->select('fo_code')
            ->selectRaw('COUNT(*) as prints')
            ->selectRaw('MAX(printed_at) as last_printed_at')
            ->groupBy('fo_code')
            ->get()
            ->keyBy('fo_code');

        return $rows->map(function ($row) use ($prints): array {
            $print = $prints->get($row->source_fo_code);
            $total = (int) $row->lines_total;
            $numbered = (int) $row->lines_numbered;

            return [
                'fo_code' => (string) $row->source_fo_code,
                'fo_name' => $row->fo_name !== null ? (string) $row->fo_name : null,
                'lines_total' => $total,
                'lines_numbered' => $numbered,
                'lines_unnumbered' => $total - $numbered,
                // The console disables the print button on this, so the
                // refusal below is a second lock and not the first thing the
                // user meets.
                'printable' => $numbered > 0,
                'prints' => $print !== null ? (int) $print->prints : 0,
                'last_printed_at' => $print?->last_printed_at,
            ];
        })->values()->all();
    }

    /**
     * Everything that goes on one FO's sheet, without recording a print.
     *
     * Used for the on-screen preview and by [print] itself, so what is shown
     * and what is printed cannot drift apart.
     *
     * @return array<string, mixed>
     */
    public function compose(string $foCode): array
    {
        $lines = RosterEntry::query()
            ->forFo($foCode)
            ->with(['district:id,name', 'extensionPlanningArea:id,name', 'farmer:id,full_name,validation_status'])
            // PMU's own serial order, so the sheet reads in the same order as
            // the file the FO was given. Nulls last, then the imported row
            // order as the tie-break — never the database's own order, which
            // would reshuffle between prints of the same unchanged FO.
            ->orderByRaw('CASE WHEN source_serial IS NULL THEN 1 ELSE 0 END')
            ->orderBy('source_serial')
            ->orderBy('source_row')
            ->get();

        $numbered = $lines->filter(fn (RosterEntry $l): bool => $l->isNumbered())->values();
        $unnumbered = $lines->reject(fn (RosterEntry $l): bool => $l->isNumbered())->values();

        $first = $lines->first();

        return [
            'fo_code' => $foCode,
            'fo_name' => $first?->source_fo_name,
            'district_name' => $first?->district?->name ?? $first?->source_district,
            'epa_name' => $first?->extensionPlanningArea?->name ?? $first?->source_epa,
            'code_format' => $this->settings->voucherCodeFormat(),
            'verification_policy' => $this->settings->verificationPolicy(),
            'totals' => [
                'lines_total' => $lines->count(),
                'lines_numbered' => $numbered->count(),
                'lines_unnumbered' => $unnumbered->count(),
                // How many of the numbered lines have found their person. An
                // officer reading the sheet wants to know which rows are
                // somebody they have already met.
                'lines_enrolled' => $numbered->filter(fn (RosterEntry $l): bool => $l->farmer_id !== null)->count(),
            ],
            'first_code' => $numbered->first()?->voucher_number ?? $numbered->first()?->voucher_code,
            'last_code' => $numbered->last()?->voucher_number ?? $numbered->last()?->voucher_code,
            'rows' => $this->present($numbered),
            'unnumbered_rows' => $this->present($unnumbered),
        ];
    }

    /**
     * Record a print and return the sheet to render, with its print row.
     *
     * The row is written **before** the PDF is rendered. If rendering then
     * fails we are left with a record of a sheet nobody received, which is
     * harmless; the other order leaves a sheet in the world with no record,
     * which is the thing the record exists to prevent.
     *
     * @return array{sheet: array<string, mixed>, print: VoucherSheetPrint}
     *
     * @throws \RuntimeException when the FO has nothing printable
     */
    public function print(string $foCode, ?User $actor, ?string $note = null, ?string $ip = null): array
    {
        $sheet = $this->compose($foCode);

        if ($sheet['totals']['lines_total'] === 0) {
            throw new \RuntimeException(
                "No beneficiaries are on the roster for FO $foCode. Import PMU's list for this FO first."
            );
        }

        if ($sheet['totals']['lines_numbered'] === 0) {
            // Said in full, because the person reading it is about to go and
            // do something else and the next step is not obvious.
            throw new \RuntimeException(
                "None of the $foCode beneficiaries has a voucher number yet, so the sheet would print an "
                .'empty column. Generate numbers for this FO first — Voucher numbering → Generate. '
                .'Numbers can only be pre-generated while the format is Sequential.'
            );
        }

        $print = $this->record($foCode, $sheet, $actor, $note, $ip);

        Auditor::log('voucher_sheet.printed', $print, [
            'fo_code' => $foCode,
            'reference' => $print->reference(),
            'reprint_number' => $print->reprint_number,
            'lines_numbered' => $print->lines_numbered,
            'lines_unnumbered' => $print->lines_unnumbered,
            'code_format' => $print->code_format->value,
            // The range, not the codes. An audit log that lists every voucher
            // number in an FO is a second copy of the sheet, in a table more
            // people can read than can print.
            'code_range' => [$print->first_code, $print->last_code],
            'note' => $note,
        ], $actor, module: 'voucher_numbering');

        return ['sheet' => $sheet, 'print' => $print];
    }

    /**
     * Write the print row, numbering it one past the highest this FO has.
     *
     * No row lock. The obvious `lockForUpdate()->count()` is wrong twice over:
     * Postgres refuses FOR UPDATE alongside an aggregate, and on the very
     * first print of an FO there are no rows to lock, so two simultaneous
     * first prints would both come out as "Print 1".
     *
     * Instead the uniqueness of `(fo_code, reprint_number)` is a constraint in
     * the schema, and a loser of the race retries against the number the
     * winner has now taken. Three attempts is generous for a human pressing
     * Print; past that something else is wrong, and failing loudly beats
     * inventing a duplicate print number.
     *
     * @param  array<string, mixed>  $sheet
     */
    private function record(
        string $foCode,
        array $sheet,
        ?User $actor,
        ?string $note,
        ?string $ip,
    ): VoucherSheetPrint {
        $attributes = [
            'fo_code' => $foCode,
            'fo_name' => $sheet['fo_name'],
            'district_name' => $sheet['district_name'],
            'lines_total' => $sheet['totals']['lines_total'],
            'lines_numbered' => $sheet['totals']['lines_numbered'],
            'lines_unnumbered' => $sheet['totals']['lines_unnumbered'],
            'first_code' => $sheet['first_code'],
            'last_code' => $sheet['last_code'],
            'code_format' => $sheet['code_format']->value,
            'verification_policy' => $sheet['verification_policy']->value,
            'printed_by_id' => $actor?->getKey(),
            'printed_ip' => $ip,
            'printed_at' => now(),
            'note' => $note,
        ];

        for ($attempt = 1; ; $attempt++) {
            $next = (int) VoucherSheetPrint::query()->forFo($foCode)->max('reprint_number') + 1;

            try {
                return VoucherSheetPrint::create([...$attributes, 'reprint_number' => $next]);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Print history, newest first. Optionally one FO's.
     *
     * @return list<array<string, mixed>>
     */
    public function prints(?string $foCode = null, int $limit = 100): array
    {
        return VoucherSheetPrint::query()
            ->when($foCode !== null, fn ($q) => $q->forFo($foCode))
            ->with('printedBy:id,name')
            ->orderByDesc('printed_at')
            ->limit($limit)
            ->get()
            ->map(fn (VoucherSheetPrint $p): array => [
                'id' => $p->getKey(),
                'reference' => $p->reference(),
                'fo_code' => $p->fo_code,
                'fo_name' => $p->fo_name,
                'district_name' => $p->district_name,
                'reprint_number' => $p->reprint_number,
                'lines_total' => $p->lines_total,
                'lines_numbered' => $p->lines_numbered,
                'lines_unnumbered' => $p->lines_unnumbered,
                'code_format' => $p->code_format->value,
                'code_range' => [$p->first_code, $p->last_code],
                'printed_by' => $p->printedBy?->name,
                'printed_at' => $p->printed_at?->toIso8601String(),
                'note' => $p->note,
            ])->values()->all();
    }

    /**
     * Roster lines as the sheet and the preview show them.
     *
     * The national ID is printed in full and unmasked. That is a decision, not
     * an oversight: the sheet's job is to let an officer identify the right
     * person in a village, and PMU already circulates the same list as a
     * spreadsheet. The controls on it are the watermark, the print reference
     * and the print record — not a mask that would make the sheet useless for
     * the one thing it is for.
     *
     * @param  Collection<int, RosterEntry>  $lines
     * @return list<array<string, mixed>>
     */
    private function present(Collection $lines): array
    {
        return $lines->map(fn (RosterEntry $line): array => [
            'id' => $line->getKey(),
            'serial' => $line->source_serial,
            'name' => $line->source_name,
            'gender' => $line->source_gender ?? $line->gender,
            'national_id' => $line->source_national_id,
            'section' => $line->source_section,
            'voucher_code' => $line->voucher_code,
            // What the member is told: the shared PMU number, not their
            // internal code. Both members of a pair print the same one.
            'voucher_number' => $line->voucher_number ?? $line->voucher_code,
            // Whether this line has met its person yet. Shown as a tick on the
            // sheet so an officer can see at a glance who still needs
            // enrolling, and deliberately NOT shown as "entitled" — a bound
            // roster line still grants nothing.
            'enrolled' => $line->farmer_id !== null,
            'enrolled_name' => $line->farmer?->full_name,
        ])->values()->all();
    }
}
