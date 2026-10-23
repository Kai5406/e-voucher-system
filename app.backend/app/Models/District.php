<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Read-only reference data — the 7 SAPP II agricultural districts (BLK,
 * LLE, LLW, DAE, DAW, MZN, MZS). Sourced from the FISP registration DB
 * via `admin-units:sync-from-fisp` and seeded by AdminUnitsSeeder.
 *
 * Note: Lilongwe East/West, Dowa East/West, and Mzimba North/South are
 * agricultural-district splits of a single Ministry of Finance vote line,
 * so `vote_code` is no longer unique on this table — the splits share
 * their parent vote.
 */
#[Fillable(['region_id', 'add_id', 'code', 'vote_code', 'name', 'sort_order'])]
class District extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * The Agricultural Development Division above this district. Nullable:
     * only the four divisions that touch the programme are mapped.
     */
    public function agriculturalDevelopmentDivision(): BelongsTo
    {
        return $this->belongsTo(AgriculturalDevelopmentDivision::class, 'add_id');
    }

    public function extensionPlanningAreas(): HasMany
    {
        return $this->hasMany(ExtensionPlanningArea::class);
    }

    public function traditionalAuthorities(): HasMany
    {
        return $this->hasMany(TraditionalAuthority::class);
    }
}
