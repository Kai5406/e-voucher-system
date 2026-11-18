<?php

namespace App\Models;

use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A role in one office. Each office has its own set, under `tenant_id`.
 *
 * No automatic office filter: the roles package loads every role into one
 * shared cache, and a filter would leave other offices' roles out of it. Each
 * list of roles uses inCurrentOffice() instead.
 */
class Role extends SpatieRole
{
    use HasUuids;

    /**
     * A role made inside an office belongs to it, however it is made.
     * Spatie's own create() sets this, but firstOrCreate() and new + save()
     * go around it.
     */
    protected static function booted(): void
    {
        static::creating(function (Role $role): void {
            if ($role->getAttribute('tenant_id') === null && Tenancy::id() !== null) {
                $role->setAttribute('tenant_id', Tenancy::id());
            }
        });
    }

    public function scopeInCurrentOffice(Builder $query): Builder
    {
        return Tenancy::id() === null
            ? $query
            : $query->where($this->qualifyColumn('tenant_id'), Tenancy::id());
    }
}
