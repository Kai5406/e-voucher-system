<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A model whose rows belong to one office.
 *
 * Reads only see the current office's rows, and a new row is labelled with
 * the current office. A new row with no office set is refused, except on the
 * few tables that also hold sign-in records.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            if (Tenancy::id() !== null) {
                $model->setAttribute('tenant_id', Tenancy::id());

                return;
            }

            if (! in_array($model->getTable(), Tenancy::SYSTEM_TABLES, true)) {
                Tenancy::idOrFail();
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
