<?php

namespace App\Console\Commands;

use App\Enums\ImportMode;
use App\Enums\ImportType;
use App\Models\ImportBatch;
use App\Services\Imports\ImportService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Console\Command;

/**
 * Run an import without a worker or a browser.
 *
 * Ported from the FISP 2026/27 redemption system and extended with --file,
 * because the first load of a PMU list happens on a server with the
 * spreadsheet sitting in a folder, before anyone has a console login.
 *
 *   # See what a file would do, change nothing (the default):
 *   php artisan imports:run --file=storage/app/private/SAPP_II.xlsx
 *
 *   # Do it:
 *   php artisan imports:run --file=storage/app/private/SAPP_II.xlsx --commit
 *
 *   # Re-run a batch somebody uploaded on screen:
 *   php artisan imports:run 01a0... --force
 */
class ImportsRunCommand extends Command
{
    protected $signature = 'imports:run
        {batch? : Import batch id (omit when using --file)}
        {--file= : Import a spreadsheet from disk instead of an existing batch}
        {--type=beneficiary_roster : What the file holds, with --file}
        {--commit : Write the rows. Without this the run is a dry run and rolls back}
        {--force : Re-run even if the batch already finished}
        {--office= : The office (code) a --file import belongs to; needed when there are two}';

    protected $description = 'Run an import batch synchronously, or import a file from disk';

    public function handle(ImportService $imports): int
    {
        // A file joins the office named on the command line; a batch runs in
        // the office that uploaded it.
        if ($this->option('file') !== null) {
            $office = Tenancy::resolveForConsole($this->option('office'));

            return Tenancy::runAs($office, function () use ($imports): int {
                $batch = $this->registerFile($imports);

                return $batch === null ? self::FAILURE : $this->runBatch($imports, $batch);
            });
        }

        $batch = $this->findBatch();

        if ($batch === null) {
            return self::FAILURE;
        }

        return Tenancy::runAs($batch->tenant_id, fn (): int => $this->runBatch($imports, $batch));
    }

    private function runBatch(ImportService $imports, ImportBatch $batch): int
    {
        if ($batch->status->isFinal() && ! $this->option('force')) {
            $this->warn("Batch is already {$batch->status->value}. Use --force to re-run.");

            return self::FAILURE;
        }

        if ($this->option('force')) {
            $batch->forceFill(['status' => 'queued', 'finished_at' => null])->save();
            $batch->errors()->delete();
        }

        $this->line("Batch {$batch->getKey()} · {$batch->type->label()} · "
            .($batch->isDryRun() ? 'DRY RUN (nothing is written)' : 'COMMIT'));

        $batch = $imports->run($batch);

        $this->info(sprintf(
            '%s: %s — %d rows, %d written, %d skipped, %d warnings, %d errors',
            $batch->original_name,
            $batch->status->value,
            $batch->processed_rows,
            $batch->created_count + $batch->updated_count,
            $batch->skipped_count,
            $batch->warning_count,
            $batch->error_count,
        ));

        $this->reportSummary($batch);

        if ($batch->failure_message) {
            $this->error($batch->failure_message);
        }

        if ($batch->isDryRun() && $batch->status->value !== 'failed') {
            $this->comment('Nothing was written. Re-run with --commit to keep it.');
        }

        return $batch->status->value === 'failed' ? self::FAILURE : self::SUCCESS;
    }

    private function registerFile(ImportService $imports): ?ImportBatch
    {
        $type = ImportType::tryFrom((string) $this->option('type'));

        if ($type === null) {
            $this->error('Unknown --type. Known: '.implode(', ', ImportType::values()));

            return null;
        }

        $path = (string) $this->option('file');

        // A relative path is relative to the project, which is what someone
        // typing a path into a terminal in the app directory expects.
        if (! is_readable($path)) {
            $path = base_path($path);
        }

        if (! is_readable($path)) {
            $this->error('Cannot read '.$this->option('file'));

            return null;
        }

        return $imports->register(
            $path,
            $type,
            $this->option('commit') ? ImportMode::Commit : ImportMode::DryRun,
        );
    }

    private function findBatch(): ?ImportBatch
    {
        $id = $this->argument('batch');

        if ($id === null) {
            $this->error('Give a batch id, or --file= to import a spreadsheet.');

            return null;
        }

        $batch = ImportBatch::query()->find($id);

        if ($batch === null) {
            $this->error('Batch not found.');

            return null;
        }

        return $batch;
    }

    /**
     * The per-level counters a parser recorded. For the roster this is the
     * data-cleaning worklist: how many rows have no usable national ID, how
     * many names repeat, what failed to resolve.
     */
    private function reportSummary(ImportBatch $batch): void
    {
        $levels = $batch->summary['per_level'] ?? [];

        if ($levels === []) {
            return;
        }

        foreach ($levels as $level => $counts) {
            $rows = [];

            foreach ($counts as $key => $value) {
                if ($value !== 0) {
                    $rows[] = [str_replace('_', ' ', (string) $key), $value];
                }
            }

            if ($rows !== []) {
                $this->newLine();
                $this->line("<comment>{$level}</comment>");
                $this->table(['', 'count'], $rows);
            }
        }
    }
}
