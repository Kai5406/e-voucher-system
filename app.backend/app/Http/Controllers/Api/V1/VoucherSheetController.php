<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VerificationPolicy;
use App\Http\Controllers\Controller;
use App\Services\VoucherSheetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The printed per-FO voucher sheet.
 *
 * Separate from [VoucherNumberingController] on purpose. That controller
 * decides what numbers exist; this one decides who may carry them out of the
 * building on paper, which is a different question with a different permission
 * and a different record.
 *
 * Reading the sheet on screen needs `voucher_numbering.view`. **Printing it
 * needs `voucher_numbering.print_sheet`**, because the printed artefact is the
 * one that can be lost, copied or sold, and under the SEQUENTIAL format it is a
 * complete list of one FO's guessable codes.
 */
class VoucherSheetController extends Controller
{
    public function __construct(private readonly VoucherSheetService $sheets) {}

    /**
     * Every FO with roster lines: how many carry a number, and when the FO was
     * last printed.
     */
    public function index(): JsonResponse
    {
        $rows = $this->sheets->index();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'fos' => count($rows),
                'printable' => count(array_filter($rows, fn (array $r): bool => $r['printable'])),
                // The console shows this as the reason the print button is off
                // for an FO, instead of leaving the user to guess.
                'why_not_printable' => 'An FO can only be printed once at least one of its '
                    .'beneficiaries carries a voucher number. Numbers can only be pre-generated '
                    .'while the format is Sequential.',
            ],
        ]);
    }

    /**
     * What a sheet would contain, without recording a print.
     *
     * The preview is deliberately free: looking at a sheet on screen is how
     * somebody decides whether it is worth printing, and charging a print
     * record for a look would make the record meaningless.
     */
    public function show(string $foCode): JsonResponse
    {
        $sheet = $this->sheets->compose($foCode);

        if ($sheet['totals']['lines_total'] === 0) {
            return response()->json([
                'message' => "No beneficiaries are on the roster for FO $foCode.",
            ], 404);
        }

        return response()->json([
            'data' => [
                ...$sheet,
                'code_format' => $sheet['code_format']->value,
                'verification_policy' => $sheet['verification_policy']->value,
            ],
            'meta' => [
                'code_format_label' => $sheet['code_format']->label(),
                'code_format_guessable' => $sheet['code_format']->isGuessable(),
                'verification_policy_label' => $sheet['verification_policy']->label(),
                'printable' => $sheet['totals']['lines_numbered'] > 0,
                'prints' => $this->sheets->prints($foCode, 20),
                // A number on a sheet authorises nothing. Repeated in the API
                // payload as well as on the paper, because the console shows
                // this response to the person about to press Print.
                'grants_nothing' => true,
            ],
        ]);
    }

    /**
     * Print the sheet. Records the print, then renders it.
     */
    public function pdf(Request $request, string $foCode): Response
    {
        $data = $request->validate([
            // Optional for a first print, and the console asks for it on a
            // reprint. "The chairperson lost the first copy" is the sentence
            // that makes a fifth print readable a year later.
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            ['sheet' => $sheet, 'print' => $print] = $this->sheets->print(
                $foCode,
                $request->user(),
                $data['note'] ?? null,
                $request->ip(),
            );
        } catch (\RuntimeException $e) {
            // A refusal the user can act on, not a server fault.
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // The print stamp on the paper, in the reader's own timezone. Storage
        // stays UTC; a sheet stamped two hours off the clock beside it is a
        // sheet nobody trusts, which is the whole point of the stamp.
        $printedAt = $print->printed_at->timezone(config('app.display_timezone'));

        $data = [
            'meta' => [
                'generated_at' => $printedAt->format('d M Y H:i'),
                'generated_by' => $print->printedBy?->name ?? 'system',
            ],
            'sheet' => $sheet,
            'print' => $print,
            'printedAt' => $printedAt,
            'subtitle' => $this->subtitle($sheet),
            'watermark' => $print->reference().' · CONFIDENTIAL',
            'policyLine' => $this->policyLine($sheet['verification_policy']),
        ];

        // Rendered twice, to put a real total in "Page 2 of 5".
        //
        // DomPDF resolves `counter(page)` but returns 0 for `counter(pages)`,
        // and the `<span class="pageNumber">` idiom is wkhtmltopdf's, not
        // DomPDF's - it silently printed "Page  of ". The only way to know the
        // total is to lay the document out and ask.
        //
        // Worth the second pass here and nowhere else: this is a numbered list
        // of live voucher codes, so a page going missing between the printer
        // and the village has to be noticeable by reading the paper.
        $first = Pdf::loadView('reports.voucher-sheet', $data);
        $first->render();
        $pages = $first->getDomPDF()->getCanvas()->get_page_count();

        $pdf = Pdf::loadView('reports.voucher-sheet', [...$data, 'pageTotal' => $pages]);

        return $pdf->stream(sprintf(
            'voucher-sheet-%s-%s.pdf',
            strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $foCode) ?? 'fo'),
            $print->printed_at->format('Y-m-d'),
        ));
    }

    /**
     * Print history. Every sheet of numbers that has left the building.
     */
    public function prints(Request $request): JsonResponse
    {
        $foCode = $request->query('fo_code');
        $rows = $this->sheets->prints(is_string($foCode) ? $foCode : null);

        return response()->json([
            'data' => $rows,
            'meta' => [
                'prints' => count($rows),
                // The useful signal in this list is repetition: a few reprints
                // are housekeeping, a run of them from one account is not.
                'reprints' => count(array_filter($rows, fn (array $r): bool => $r['reprint_number'] > 1)),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $sheet
     */
    private function subtitle(array $sheet): string
    {
        return collect([
            $sheet['fo_name'],
            $sheet['district_name'] ? $sheet['district_name'].' district' : null,
            $sheet['epa_name'] ? $sheet['epa_name'].' EPA' : null,
        ])->filter()->implode(' · ') ?: 'Farmer organisation '.$sheet['fo_code'];
    }

    /**
     * What the sheet tells the counter it must check.
     *
     * Read off the policy in force rather than hard-coded, so a sheet printed
     * after the rule is tightened says the tightened rule. A sheet that
     * instructs a counter to do less than the system will accept is worse than
     * no instruction.
     */
    private function policyLine(VerificationPolicy $policy): string
    {
        return match ($policy) {
            VerificationPolicy::BIOMETRIC => 'the beneficiary’s fingerprint',
            VerificationPolicy::SECOND_FACTOR => 'the beneficiary’s fingerprint or their national ID card',
        };
    }
}
