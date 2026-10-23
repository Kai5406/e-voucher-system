<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ADD — Agricultural Development Division, the tier above district and the
 * first step of PMU's registration cascade:
 *
 *     ADD -> District -> EPA -> Section -> FO -> Beneficiary
 *
 * Read-only reference data. The eight divisions are seeded by the migration
 * that creates this table, because the FISP CSVs the rest of the admin-unit
 * cluster comes from have no ADD column.
 */
#[Fillable(['code', 'name', 'sort_order'])]
class AgriculturalDevelopmentDivision extends Model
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

    public function districts(): HasMany
    {
        return $this->hasMany(District::class, 'add_id');
    }
}
