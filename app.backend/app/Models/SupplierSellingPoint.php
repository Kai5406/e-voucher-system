<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** The link row: this agro-dealer sells at this selling point. */
class SupplierSellingPoint extends Pivot
{
    use BelongsToTenant, HasUuids;

    protected $table = 'supplier_selling_points';

    public $incrementing = false;

    protected $keyType = 'string';
}
