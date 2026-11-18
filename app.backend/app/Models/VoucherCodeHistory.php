<?php

namespace App\Models;

use App\Enums\VoucherCodeFormat;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A voucher number that used to be in use.
 *
 * These rows are never deleted and never reused. A beneficiary holding a
 * printed sheet, an old SMS or a number written in a notebook must still be
 * served, and this table is the only thing that makes that possible: lookup
 * checks the live code, then here.
 *
 * [was_communicated] is the field that drives the reprint report. A number
 * that was only ever in the database costs nothing to change; one that reached
 * a beneficiary has to be chased.
 */
#[Fillable([
    'voucher_id',
    'code',
    'format',
    'was_communicated',
    'retired_at',
    'recalibration_id',
    'retired_by_id',
])]
class VoucherCodeHistory extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'voucher_code_history';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => VoucherCodeFormat::class,
            'was_communicated' => 'boolean',
            'retired_at' => 'datetime',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function recalibration(): BelongsTo
    {
        return $this->belongsTo(VoucherRecalibration::class);
    }

    public function retiredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retired_by_id');
    }
}
