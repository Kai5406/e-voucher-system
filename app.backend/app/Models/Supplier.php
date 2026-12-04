<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An agro-dealer: the company (SFFRFM) behind one or more selling points.
 * Named `Supplier` as in FISP; the console calls it an agro-dealer.
 */
#[Fillable(['code', 'name', 'is_active'])]
class Supplier extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function sellingPoints(): BelongsToMany
    {
        return $this->belongsToMany(AgroDealer::class, 'supplier_selling_points', 'supplier_id', 'agro_dealer_id')
            ->using(SupplierSellingPoint::class)
            ->withTimestamps();
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class);
    }
}
