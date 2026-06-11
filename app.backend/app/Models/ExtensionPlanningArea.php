<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Extension Planning Area — Ministry of Agriculture's field unit beneath
 * a district. Has many sections, which farmers register against.
 */
#[Fillable(['district_id', 'code', 'name'])]
class ExtensionPlanningArea extends Model
{
    use HasUuids;

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'epa_id');
    }
}
