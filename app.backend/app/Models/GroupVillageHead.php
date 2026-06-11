<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Group Village Head — customary tier beneath a Traditional Authority.
 * Has many villages.
 */
#[Fillable(['ta_id', 'code', 'name'])]
class GroupVillageHead extends Model
{
    use HasUuids;

    public function traditionalAuthority(): BelongsTo
    {
        return $this->belongsTo(TraditionalAuthority::class, 'ta_id');
    }

    public function villages(): HasMany
    {
        return $this->hasMany(Village::class, 'gvh_id');
    }
}
