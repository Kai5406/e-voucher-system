<?php

namespace Database\Seeders;

use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Database\Seeder;

/**
 * Syncs the permission catalog into the `permissions` table and grants the
 * default starter permissions to the seeded officer / dealer / mne roles.
 * Admin is the super-role and needs no grants (handled by Gate::before).
 *
 * Idempotent — safe to re-run.
 */
class PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $result = (new PermissionsService(new PermissionsCatalog))->seedDefaults();

        $this->command?->info(sprintf(
            'Permissions seeded: %d created, %d removed, %d total. Defaults granted to %d core roles.',
            $result['sync']['created'],
            $result['sync']['removed'],
            $result['sync']['total'],
            count($result['grants']),
        ));
    }
}
