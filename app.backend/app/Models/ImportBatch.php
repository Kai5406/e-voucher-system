<?php

namespace App\Models;

use App\Enums\ImportMode;
use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'type', 'source_disk', 'source_path', 'original_name', 'format_detected', 'mode', 'scope', 'options', 'status',
    'total_rows', 'processed_rows', 'created_count', 'updated_count', 'skipped_count', 'warning_count', 'error_count',
    'error_report_path', 'summary', 'failure_message', 'started_at', 'finished_at', 'uploaded_by_id',
])]
/**
 * One uploaded file. Ported from the FISP 2026/27 redemption system, whose
 * import pipeline this project reuses wholesale — see
 * App\Services\Imports\ImportService for what changed and why.
 */
class ImportBatch extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ImportType::class,
            'mode' => ImportMode::class,
            'status' => ImportStatus::class,
            'scope' => 'array',
            'options' => 'array',
            'summary' => 'array',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'created_count' => 'integer',
            'updated_count' => 'integer',
            'skipped_count' => 'integer',
            'warning_count' => 'integer',
            'error_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportBatchError::class);
    }

    public function isDryRun(): bool
    {
        return $this->mode === ImportMode::DryRun;
    }

    /**
     * @return array<string, mixed>
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return data_get($this->options ?? [], $key, $default);
    }
}
