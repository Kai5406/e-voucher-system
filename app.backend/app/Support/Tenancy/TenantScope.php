<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Only the current office's rows. With no office set (sign-in, webhooks,
 * maintenance commands) nothing is filtered.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (Tenancy::id() !== null) {
            $builder->where($model->qualifyColumn('tenant_id'), Tenancy::id());
        }
    }
}
