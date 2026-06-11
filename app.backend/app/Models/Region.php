<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Top of the Malawi admin tree — North, Central, South. Read-only,
 * seeded from database/data/admin_units/regions.csv.
 */
#[Fillable(['code', 'name'])]
class Region extends Model
{
    use HasUuids;

    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
    }
}
