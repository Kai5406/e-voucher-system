<?php

namespace App\Models;

use App\Enums\VoucherCodeFormat;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One renumbering run: what it would do, or what it did.
 *
 * Dry runs are kept alongside applied runs on purpose. The plan somebody
 * reviewed is the evidence for the change they approved, and a dry run that
 * found a problem is worth keeping even though nothing happened.
 */
#[Fillable([
    'mode',
    'from_format',
    'to_format',
    'scope_fo_code',
    'vouchers_examined',
    'vouchers_renumbered',
    'roster_lines_numbered',
    'reprints_needed',
    'problems',
    'note',
    'performed_by_id',
])]
class VoucherRecalibration extends Model
{
    use BelongsToTenant, HasUuids;

    public const MODE_DRY_RUN = 'DRY_RUN';

    public const MODE_APPLIED = 'APPLIED';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_format' => VoucherCodeFormat::class,
            'to_format' => VoucherCodeFormat::class,
            'vouchers_examined' => 'integer',
            'vouchers_renumbered' => 'integer',
            'roster_lines_numbered' => 'integer',
            'reprints_needed' => 'integer',
            'problems' => 'array',
        ];
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_id');
    }

    /** @return HasMany<VoucherCodeHistory, $this> */
    public function retiredCodes(): HasMany
    {
        return $this->hasMany(VoucherCodeHistory::class, 'recalibration_id');
    }

    public function wasApplied(): bool
    {
        return $this->mode === self::MODE_APPLIED;
    }

    /**
     * Whether anybody has to be told about this run.
     *
     * The question the report exists to answer. A run that changed only
     * numbers nobody had seen is finished when it commits; one that changed a
     * number already on a sheet is not finished until the sheet is reprinted.
     */
    public function needsFollowUp(): bool
    {
        return $this->reprints_needed > 0;
    }
}
