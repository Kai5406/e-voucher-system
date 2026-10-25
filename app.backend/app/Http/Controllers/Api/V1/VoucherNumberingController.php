<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VoucherCodeFormat;
use App\Http\Controllers\Controller;
use App\Models\VoucherRecalibration;
use App\Services\SettingsService;
use App\Services\VoucherNumberService;
use App\Services\VoucherRecalibrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The voucher numbering format, and renumbering when it changes.
 *
 * Everything destructive here is dry-run-first. `plan` reports what `apply`
 * would do and changes nothing; `apply` is the only call that writes. That is
 * the same shape as the roster import, for the same reason: nobody should
 * renumber a district to find out what happens.
 */
class VoucherNumberingController extends Controller
{
    public function __construct(
        private readonly VoucherNumberService $numbers,
        private readonly VoucherRecalibrationService $recalibration,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Where numbering stands: the current format, and how much of the roster
     * carries a number.
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->numbers->status(),
            'meta' => [
                'formats' => collect(VoucherCodeFormat::cases())
                    ->map(fn (VoucherCodeFormat $f): array => [
                        'value' => $f->value,
                        'label' => $f->label(),
                        'example' => $f->example(),
                        // Carried so the console can warn, in the UI, that one
                        // of these formats needs a second factor at the
                        // counter. It is not a detail to bury in a doc.
                        'guessable' => $f->isGuessable(),
                        'can_pre_generate' => $f->canPreGenerate(),
                    ])->all(),
                'fos_awaiting_numbers' => $this->numbers->fosAwaitingNumbers(),
            ],
        ]);
    }

    /**
     * Change the format for numbers issued from now on.
     *
     * Does **not** renumber anything that exists. That is deliberate and it is
     * the safe default: flipping a setting must never silently invalidate a
     * sheet somebody is holding. Renumbering is [recalibrate], asked for
     * separately, dry run first.
     */
    public function setFormat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::enum(VoucherCodeFormat::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $format = VoucherCodeFormat::from($data['format']);

        $this->settings->setVoucherCodeFormat(
            $format,
            $request->user(),
            $data['note'] ?? null,
        );

        return response()->json([
            'data' => $this->numbers->status(),
            'meta' => [
                'message' => 'New vouchers will use '.$format->label().'. '.
                    'Nothing already issued has changed.',
                // Said plainly, because the next question is always "so are
                // the old ones renumbered?" and the answer is no.
                'existing_vouchers_unchanged' => true,
            ],
        ]);
    }

    /**
     * Put sequential numbers onto roster lines so a sheet can be printed.
     *
     * `dry_run` defaults to **true**. A caller that wants to write has to say
     * so; the easy call is the safe one.
     */
    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fo_code' => ['nullable', 'string', 'max:40'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $dryRun = (bool) ($data['dry_run'] ?? true);

        $fos = isset($data['fo_code'])
            ? [$data['fo_code']]
            : $this->numbers->fosAwaitingNumbers();

        $results = [];
        foreach ($fos as $fo) {
            $results[] = $this->numbers->generateForFo(
                $fo,
                $dryRun,
                null,
                $request->user(),
            );
        }

        return response()->json([
            'data' => $results,
            'meta' => [
                'dry_run' => $dryRun,
                'fos' => count($results),
                'numbered' => array_sum(array_column($results, 'numbered')),
                'skipped' => array_sum(array_column($results, 'skipped')),
                // A number on a roster line is a label waiting for a person.
                // Said here because the console shows this response to
                // somebody who is about to print it.
                'grants_nothing' => true,
            ],
        ]);
    }

    /**
     * Renumber existing vouchers into a different format.
     *
     * The dangerous one. `dry_run` defaults to true and the response is a
     * plan: how many vouchers would change, what the run would refuse, and —
     * the part that matters — which beneficiaries are holding a number that
     * would stop being theirs.
     */
    public function recalibrate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::enum(VoucherCodeFormat::class)],
            'fo_code' => ['nullable', 'string', 'max:40'],
            'dry_run' => ['nullable', 'boolean'],
            // Required for a real run. Renumbering is a decision, and a
            // decision with nobody's reasoning attached is one nobody can
            // defend six months later.
            'note' => [
                'nullable', 'string', 'min:10', 'max:500',
                Rule::requiredIf(fn () => $request->boolean('dry_run') === false
                    && $request->has('dry_run')),
            ],
        ]);

        $format = VoucherCodeFormat::from($data['format']);
        $dryRun = (bool) ($data['dry_run'] ?? true);
        $foCode = $data['fo_code'] ?? null;

        $run = $dryRun
            ? $this->recalibration->plan($format, $foCode, $request->user(), $data['note'] ?? null)
            : $this->recalibration->apply($format, $foCode, $request->user(), $data['note'] ?? null);

        return response()->json($this->runPayload($run), $dryRun ? 200 : 201);
    }

    /**
     * A past run, with the list of who needs a reprint.
     */
    public function runShow(VoucherRecalibration $recalibration): JsonResponse
    {
        return response()->json($this->runPayload($recalibration));
    }

    /**
     * Every run, newest first. The history of a decision that keeps changing.
     */
    public function runs(): JsonResponse
    {
        $runs = VoucherRecalibration::query()
            ->with('performedBy:id,name')
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $runs->map(fn (VoucherRecalibration $run): array => [
                'id' => $run->getKey(),
                'mode' => $run->mode,
                'from_format' => $run->from_format?->value,
                'to_format' => $run->to_format->value,
                'scope_fo_code' => $run->scope_fo_code,
                'vouchers_renumbered' => $run->vouchers_renumbered,
                'reprints_needed' => $run->reprints_needed,
                'needs_follow_up' => $run->needsFollowUp(),
                'performed_by' => $run->performedBy?->name,
                'created_at' => $run->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function runPayload(VoucherRecalibration $run): array
    {
        return [
            'data' => [
                'id' => $run->getKey(),
                'mode' => $run->mode,
                'applied' => $run->wasApplied(),
                'from_format' => $run->from_format?->value,
                'to_format' => $run->to_format->value,
                'scope_fo_code' => $run->scope_fo_code,
                'vouchers_examined' => $run->vouchers_examined,
                'vouchers_renumbered' => $run->vouchers_renumbered,
                'roster_lines_numbered' => $run->roster_lines_numbered,
                'reprints_needed' => $run->reprints_needed,
                'problems' => $run->problems ?? [],
                'note' => $run->note,
                'performed_at' => $run->created_at?->toIso8601String(),
            ],
            'meta' => [
                'needs_follow_up' => $run->needsFollowUp(),
                // Only an applied run has anybody to chase. A dry run's
                // reprint count is a warning about what would happen.
                'reprints' => $run->wasApplied()
                    ? $this->recalibration->reprintReport($run)
                    : [],
                'retired_codes_still_work' => true,
            ],
        ];
    }
}
