<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Services\Imports\ImportService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs one import batch on the queue. Long work never runs inline in a
 * request (CLAUDE.md §5).
 */
class RunImportBatch implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * A national list of a million farmers takes about an hour (≈2.5 ms a
     * row on the dev laptop). The queue connection's `retry_after` must be
     * longer than this, or a second worker re-delivers the job mid-run
     * (documentation/17 "Queue workers").
     */
    public const TIMEOUT = 14400;

    public int $timeout = self::TIMEOUT;

    public int $tries = 1;

    public function __construct(public readonly string $batchId) {}

    public function handle(ImportService $imports): void
    {
        $batch = ImportBatch::query()->find($this->batchId);
        if ($batch === null) {
            return;
        }
        // The office is in the job's payload already; the batch's own office
        // is the one that counts if the two ever disagree.
        Tenancy::runAs($batch->tenant_id, fn () => $imports->run($batch));
    }
}
