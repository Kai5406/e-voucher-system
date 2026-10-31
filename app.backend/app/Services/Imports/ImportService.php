<?php

namespace App\Services\Imports;

use App\Enums\ImportMode;
use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Jobs\RunImportBatch;
use App\Models\AuditEvent;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Auditor;
use App\Services\FoGroupService;
use App\Services\Imports\Parsers\BeneficiaryRosterParser;
use App\Services\Imports\Parsers\ImportParser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Upload → batch → job → parser → report.
 *
 * Ported from the FISP 2026/27 redemption system, where this pipeline has run
 * against real Ministry spreadsheets. Three things changed for this project:
 * errors are raised as Laravel ValidationException rather than FISP's own
 * DomainException, Auditor::log carries the failure outcome instead of a
 * separate failure() helper, and `query()` has no jurisdiction filter because
 * uploading is an HQ permission here.
 *
 * The two properties worth protecting when editing this:
 *
 *  - **A commit runs inside one transaction.** Half an imported file is worse
 *    than none, because nobody can tell which half.
 *  - **A dry run does the identical work and rolls back**, so its counts and
 *    row warnings are exactly what a commit would produce. A dry run that
 *    took a shortcut would be a dry run nobody could trust.
 */
class ImportService
{
    public const DISK = 'local';

    /**
     * @var array<string, class-string<ImportParser>>
     */
    private const PARSERS = [
        ImportType::BeneficiaryRoster->value => BeneficiaryRosterParser::class,
    ];

    /**
     * Accept a file, store it, and queue the run.
     *
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>|null  $scope
     */
    public function upload(
        User $actor,
        UploadedFile $file,
        ImportType $type,
        ImportMode $mode,
        array $options = [],
        ?array $scope = null,
    ): ImportBatch {
        if (! isset(self::PARSERS[$type->value])) {
            throw ValidationException::withMessages([
                'type' => "Imports of type '{$type->label()}' are not available yet.",
            ]);
        }

        $batch = new ImportBatch([
            'type' => $type,
            'source_disk' => self::DISK,
            'source_path' => '',
            'original_name' => substr($file->getClientOriginalName(), 0, 255),
            'mode' => $mode,
            'scope' => $scope,
            'options' => $options,
            'status' => ImportStatus::Queued,
            'uploaded_by_id' => $actor->getKey(),
        ]);
        $batch->save();

        $extension = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $path = "imports/{$batch->getKey()}/source.{$extension}";
        Storage::disk(self::DISK)->putFileAs("imports/{$batch->getKey()}", $file, "source.{$extension}");
        $batch->forceFill(['source_path' => $path])->save();

        // Detect now, not in the job: an operator who picked the wrong file
        // should be told while they are still looking at the screen.
        try {
            $batch->forceFill([
                'format_detected' => FormatDetector::detect(new SpreadsheetReader(Storage::disk(self::DISK)->path($path))),
            ])->save();
        } catch (Throwable $e) {
            return $this->fail($batch, 'Unreadable file: '.$e->getMessage());
        }

        Auditor::log('imports.started', $batch, [
            'type' => $type->value,
            'mode' => $mode->value,
            'file' => $batch->original_name,
            'format' => $batch->format_detected,
        ], $actor);

        RunImportBatch::dispatch($batch->getKey());

        return $batch->refresh();
    }

    /**
     * Register a file already on disk, without an HTTP upload. For
     * `imports:run --file=`, which is how the first load of a PMU list is
     * done on a server.
     */
    public function register(
        string $absolutePath,
        ImportType $type,
        ImportMode $mode,
        ?User $actor = null,
    ): ImportBatch {
        if (! is_readable($absolutePath)) {
            throw ValidationException::withMessages(['file' => "Cannot read {$absolutePath}."]);
        }

        $batch = new ImportBatch([
            'type' => $type,
            'source_disk' => self::DISK,
            'source_path' => '',
            'original_name' => substr(basename($absolutePath), 0, 255),
            'mode' => $mode,
            'status' => ImportStatus::Queued,
            'uploaded_by_id' => $actor?->getKey(),
        ]);
        $batch->save();

        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION) ?: 'xlsx');
        $path = "imports/{$batch->getKey()}/source.{$extension}";
        Storage::disk(self::DISK)->put($path, file_get_contents($absolutePath));
        $batch->forceFill(['source_path' => $path])->save();

        try {
            $batch->forceFill([
                'format_detected' => FormatDetector::detect(new SpreadsheetReader(Storage::disk(self::DISK)->path($path))),
            ])->save();
        } catch (Throwable $e) {
            return $this->fail($batch, 'Unreadable file: '.$e->getMessage());
        }

        return $batch->refresh();
    }

    /**
     * Execute a batch (called by the job or `imports:run`).
     */
    public function run(ImportBatch $batch): ImportBatch
    {
        $batch->refresh();

        if ($batch->status->isFinal()) {
            return $batch;
        }

        // A worker already has it: a re-delivery after the queue's
        // `retry_after` must not run the same file twice. A run older than
        // the job timeout is dead and may restart.
        if ($batch->status === ImportStatus::Processing
            && $batch->started_at !== null
            && $batch->started_at->gt(now()->subSeconds(RunImportBatch::TIMEOUT))) {
            return $batch;
        }

        $parserClass = self::PARSERS[$batch->type->value] ?? null;

        if ($parserClass === null) {
            return $this->fail($batch, 'No parser for '.$batch->type->value);
        }

        /** @var ImportParser $parser */
        $parser = app($parserClass);

        $batch->forceFill([
            'status' => ImportStatus::Processing,
            'started_at' => now(),
            'failure_message' => null,
        ])->save();

        $context = new ImportContext($batch, $batch->isDryRun());
        $path = Storage::disk($batch->source_disk)->path($batch->source_path);

        try {
            $reader = new SpreadsheetReader($path);
            $format = $batch->format_detected ?: FormatDetector::detect($reader);

            if (! in_array($format, $parser->formats(), true)) {
                return $this->fail(
                    $batch,
                    "This file does not look like a {$batch->type->label()} file (detected: {$format})."
                );
            }

            $context->total = array_sum($reader->rowCounts());

            DB::beginTransaction();

            try {
                $parser->run($reader, $format, $context);

                // Inside the same transaction, so a list and its FO groups
                // land together or not at all. See FoGroupService.
                if (! $context->dryRun && ! $context->isCancelled()
                    && $batch->type === ImportType::BeneficiaryRoster) {
                    $context->perLevel['fo_groups'] = app(FoGroupService::class)->ensureForRoster();
                }

                $context->dryRun || $context->isCancelled() ? DB::rollBack() : DB::commit();
            } catch (Throwable $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (Throwable $e) {
            $context->flushErrors();

            return $this->fail($batch, $e->getMessage(), $context);
        }

        $context->flushErrors();

        $status = $context->isCancelled()
            ? ImportStatus::Cancelled
            : ($context->errors > 0 ? ImportStatus::CompletedWithErrors : ImportStatus::Completed);

        $batch->forceFill([
            'status' => $status,
            'total_rows' => $context->total,
            'processed_rows' => $context->processed,
            'created_count' => $context->created,
            'updated_count' => $context->updated,
            'skipped_count' => $context->skipped,
            'warning_count' => $context->warnings,
            'error_count' => $context->errors,
            'summary' => [
                'per_level' => $context->perLevel,
                'dropped_errors' => $context->droppedErrors(),
                'dry_run' => $context->dryRun,
            ],
            'finished_at' => now(),
        ])->save();

        Auditor::log(
            $status === ImportStatus::Cancelled ? 'imports.cancelled' : 'imports.completed',
            $batch,
            [
                'type' => $batch->type->value,
                'mode' => $batch->mode->value,
                'created' => $context->created,
                'updated' => $context->updated,
                'errors' => $context->errors,
                'warnings' => $context->warnings,
            ],
            $batch->uploadedBy,
        );

        return $batch->refresh();
    }

    public function cancel(User $actor, ImportBatch $batch): ImportBatch
    {
        if ($batch->status->isFinal()) {
            throw ValidationException::withMessages(['batch' => 'This import has already finished.']);
        }

        if ($batch->status === ImportStatus::Queued) {
            $batch->forceFill(['status' => ImportStatus::Cancelled, 'finished_at' => now()])->save();
            Auditor::log('imports.cancelled', $batch, [], $actor);

            return $batch;
        }

        // Processing: flag it on the side connection, and the running job
        // sees the flag on its next progress push and rolls itself back.
        //
        // On SQLite there are no side writes (see ImportContext), so the
        // running job will never see the flag. Say so rather than leaving
        // somebody watching a "cancelling" batch that never cancels.
        if (! ImportContext::supportsSideWrites()) {
            throw ValidationException::withMessages([
                'batch' => 'A running import cannot be cancelled on this database. Let it finish.',
            ]);
        }

        ImportContext::progressConnection()
            ->table('import_batches')
            ->where('id', $batch->getKey())
            ->update(['status' => ImportStatus::Cancelled->value, 'updated_at' => now()]);

        Auditor::log('imports.cancel_requested', $batch, [], $actor);

        return $batch->refresh();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ImportBatch>
     */
    public function query(array $filters = []): Builder
    {
        $query = ImportBatch::query()->with('uploadedBy:id,name,email');

        foreach (['type', 'status', 'mode'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, (string) $filters[$filter]);
            }
        }

        return $query->orderByDesc('created_at');
    }

    private function fail(ImportBatch $batch, string $message, ?ImportContext $context = null): ImportBatch
    {
        $batch->forceFill([
            'status' => ImportStatus::Failed,
            'failure_message' => substr($message, 0, 2000),
            'finished_at' => now(),
            'processed_rows' => $context?->processed ?? 0,
            'error_count' => $context?->errors ?? 0,
        ])->save();

        Auditor::log('imports.failed', $batch, ['error' => $message], $batch->uploadedBy, AuditEvent::OUTCOME_FAILURE);

        return $batch->refresh();
    }
}
