<?php

namespace App\Models;

use App\Enums\ImportErrorSeverity;
use App\Enums\ImportErrorType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One rejected or warned source row. Append-only.
 */
#[Fillable(['import_batch_id', 'sheet', 'row_number', 'key_value', 'error_type', 'severity', 'message', 'row_data', 'created_at'])]
class ImportBatchError extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'error_type' => ImportErrorType::class,
            'severity' => ImportErrorSeverity::class,
            'row_data' => 'array',
            'row_number' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
