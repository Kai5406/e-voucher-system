<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Section — leaf of the agricultural-extension tier. One EPA owns many
 * sections; each section serves one or more villages (via pivot).
 */
#[Fillable(['epa_id', 'code', 'name'])]
class Section extends Model
{
    use HasUuids;

    public function extensionPlanningArea(): BelongsTo
    {
        return $this->belongsTo(ExtensionPlanningArea::class, 'epa_id');
    }

    public function villages(): BelongsToMany
    {
        return $this->belongsToMany(Village::class, 'section_village');
    }
}
