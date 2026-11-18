<?php

namespace App\Models;

use App\Enums\SmsDeliveryStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'recipient',
    'message',
    'template_code',
    'gateway',
    'voucher_id',
    'farmer_id',
    'message_id',
    'status',
    'status_code',
    'delivery_status',
    'failure_reason',
    'delivered_at',
    'cost',
    'cost_value',
    'currency',
    'created_at',
])]
class SmsLog extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * Append-only by design: a message either went out or it did not, and the
     * row records which. There is no `updated_at` because the only writes after
     * creation are delivery-state transitions, each of which is stamped by its
     * own column (`delivered_at`) or arrives through a receipt we can replay.
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'cost_value' => 'decimal:4',
            'delivery_status' => SmsDeliveryStatus::class,
            'created_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }
}
