<?php

namespace App\Support\Tenancy;

use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * `exists:` and `unique:` rules, inside the current office.
 *
 * Without this, `exists:groups,id` would accept another office's group, and
 * `unique:farmers,national_id` would refuse a person only because another
 * office has them. Both rules go through here, so neither can cross offices.
 */
class TenantPresenceVerifier extends DatabasePresenceVerifier
{
    protected function table($table)
    {
        $query = parent::table($table);

        if (Tenancy::id() !== null && Tenancy::isOfficeLookupTable($table)) {
            $query->where($table.'.tenant_id', Tenancy::id());
        }

        return $query;
    }
}
