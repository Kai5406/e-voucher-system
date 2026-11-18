<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One administrator-changeable programme setting.
 *
 * Read through [\App\Services\SettingsService], never directly — the service
 * is what caches, audits and falls back. A model used straight from a
 * controller would quietly skip all three.
 */
#[Fillable(['key', 'value', 'note', 'updated_by_id'])]
class SystemSetting extends Model
{
    use BelongsToTenant, HasUuids;

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }
}
