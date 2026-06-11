<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Village — leaf of the customary tier. Linked to one or more agricultural
 * sections via the section_village pivot. ~10,000 rows in scope.
 */
#[Fillable(['gvh_id', 'code', 'name'])]
class Village extends Model
{
    use HasUuids;

    public function groupVillageHead(): BelongsTo
    {
        return $this->belongsTo(GroupVillageHead::class, 'gvh_id');
    }

    /**
     * Sections that serve this village (sparse — ~15% of villages have any).
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'section_village');
    }
}
