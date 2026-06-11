<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Traditional Authority — the customary/political tier beneath a district.
 * Sibling of EPA in the data model; has many GVHs.
 */
#[Fillable(['district_id', 'code', 'name'])]
class TraditionalAuthority extends Model
{
    use HasUuids;

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function groupVillageHeads(): HasMany
    {
        return $this->hasMany(GroupVillageHead::class, 'ta_id');
    }
}
