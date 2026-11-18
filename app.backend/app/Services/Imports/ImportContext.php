<?php

namespace App\Services\Imports;

use App\Enums\ImportErrorSeverity;
use App\Enums\ImportErrorType;
use App\Enums\ImportStatus;
use App\Models\ImportBatch;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Per-run state handed to a parser: counters, row errors (buffered, written
 * after the transaction decision so dry runs keep their report), progress
 * and cancellation.
 */
class ImportContext
{
    public const MAX_STORED_ERRORS = 50000;

    public int $created = 0;

    public int $updated = 0;

    public int $skipped = 0;

    public int $warnings = 0;

    public int $errors = 0;

    public int $processed = 0;

    public int $total = 0;

    /**
     * @var array<string, array<string, int>>
     */
    public array $perLevel = [];

    /**
     * @var list<array<string, mixed>>
     */
    private array $errorBuffer = [];

    private int $droppedErrors = 0;

    private bool $cancelled = false;

    private int $sinceProgress = 0;

    public function __construct(public readonly ImportBatch $batch, public readonly bool $dryRun) {}

    /**
     * @param  array<string, mixed>|null  $rowData
     */
    public function error(?string $sheet, int $row, ImportErrorType $type, string $message, ?string $keyValue = null, ?array $rowData = null, ImportErrorSeverity $severity = ImportErrorSeverity::Error): void
    {
        $severity === ImportErrorSeverity::Error ? $this->errors++ : $this->warnings++;

        if (count($this->errorBuffer) >= self::MAX_STORED_ERRORS) {
            $this->droppedErrors++;

            return;
        }
        $this->errorBuffer[] = [
            'id' => (string) Str::orderedUuid(),
            'import_batch_id' => $this->batch->getKey(),
            'tenant_id' => $this->batch->tenant_id,
            'sheet' => $sheet === null ? null : Str::limit($sheet, 64, ''),
            'row_number' => $row,
            'key_value' => $keyValue === null ? null : Str::limit($keyValue, 64, ''),
            'error_type' => $type->value,
            'severity' => $severity->value,
            'message' => Str::limit($message, 500, ''),
            'row_data' => $rowData === null ? null : json_encode($rowData, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $rowData
     */
    public function warning(?string $sheet, int $row, ImportErrorType $type, string $message, ?string $keyValue = null, ?array $rowData = null): void
    {
        $this->error($sheet, $row, $type, $message, $keyValue, $rowData, ImportErrorSeverity::Warning);
    }

    public function count(string $level, string $outcome): void
    {
        $this->perLevel[$level][$outcome] = ($this->perLevel[$level][$outcome] ?? 0) + 1;
        match ($outcome) {
            'created' => $this->created++,
            'updated' => $this->updated++,
            'skipped' => $this->skipped++,
            default => null,
        };
    }

    /**
     * Call once per source row. Pushes progress to the batch row every 200
     * rows on a separate connection so pollers see it mid-transaction, and
     * checks for cancellation.
     */
    public function tick(): void
    {
        $this->processed++;
        $this->sinceProgress++;
        if ($this->sinceProgress >= 200) {
            $this->sinceProgress = 0;
            $this->pushProgress();
        }
    }

    public function isCancelled(): bool
    {
        return $this->cancelled;
    }

    public function pushProgress(): void
    {
        if (! self::supportsSideWrites()) {
            return;
        }

        try {
            $connection = self::progressConnection();
            $connection->table('import_batches')->where('id', $this->batch->getKey())->update([
                'processed_rows' => $this->processed,
                'total_rows' => $this->total,
                'error_count' => $this->errors,
                'warning_count' => $this->warnings,
                'created_count' => $this->created,
                'updated_count' => $this->updated,
                'updated_at' => now(),
            ]);
            $status = $connection->table('import_batches')->where('id', $this->batch->getKey())->value('status');
            if ($status === ImportStatus::Cancelled->value) {
                $this->cancelled = true;
            }
        } catch (\Throwable) {
            // Progress is best-effort; the run itself must not fail on it.
        }
    }

    /**
     * Persist the buffered errors (after commit or rollback).
     */
    public function flushErrors(): void
    {
        foreach (array_chunk($this->errorBuffer, 500) as $chunk) {
            DB::table('import_batch_errors')->insert($chunk);
        }
        $this->errorBuffer = [];
    }

    public function droppedErrors(): int
    {
        return $this->droppedErrors;
    }

    /**
     * Whether a second connection can write while the import transaction is
     * open.
     *
     * SQLite cannot: the file takes one writer at a time, so the progress
     * UPDATE blocks on the lock the import itself is holding and waits out
     * the busy timeout — every 200 rows. A 23,000-row file that takes two
     * minutes on Postgres never finishes at all. This is not a theoretical
     * concern: it is how this was found.
     *
     * Progress reporting is a nicety; finishing is not. So on SQLite the
     * push is skipped, which also disables mid-run cancellation there. The
     * tests and a laptop run on SQLite; production is Postgres and keeps
     * both features.
     */
    public static function supportsSideWrites(): bool
    {
        $default = (string) config('database.default');

        return config("database.connections.{$default}.driver") !== 'sqlite';
    }

    /**
     * A second connection with the same settings as the default, so
     * progress writes commit independently of the import transaction.
     */
    public static function progressConnection(): ConnectionInterface
    {
        $default = config('database.default');
        if (! config()->has('database.connections.import_progress')) {
            config(['database.connections.import_progress' => config("database.connections.{$default}")]);
        }

        return DB::connection('import_progress');
    }
}
