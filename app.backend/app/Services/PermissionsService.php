<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionsCatalog;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class PermissionsService
{
    /**
     * Starter permission grants for the seeded core roles. Roles created
     * later via the matrix are NOT seeded — admins curate them by hand.
     *
     * Admin is the super-role (Gate::before short-circuit) and needs no
     * explicit grants here.
     *
     * @var array<string, array<int, string>>
     */
    private const DEFAULT_GRANTS = [
        'officer' => [
            'groups.view', 'groups.update', 'groups.create', 'groups.validate',
            'farmers.view', 'farmers.update', 'farmers.create', 'farmers.delete', 'farmers.validate',
            // Capturing a fingerprint is the enumerator's job. Reading a
            // stored template is not, and farmers.read_biometrics is
            // deliberately granted to no role here.
            'farmers.enrol_biometrics',
            'seasons.view',
            'packages.view',
            'vouchers.view',
            'dealers.view',
            'redemptions.view',
            'notifications.view',
            'dashboards.view',
            'reports.view',
            'audit.view', 'audit.export',
            'locations.view',
            'roster.view', 'roster.match',
        ],
        'dealer' => [
            'vouchers.view',
            'redemptions.create',
            'locations.view',
        ],
        'mne' => [
            'groups.view',
            'farmers.view',
            'seasons.view',
            'packages.view',
            'vouchers.view',
            'dealers.view',
            'redemptions.view',
            'notifications.view', 'notifications.export',
            'dashboards.view',
            'reports.view',
            'audit.view', 'audit.export',
            'locations.view',
            'roster.view', 'roster.export',
        ],
    ];

    public function __construct(private readonly PermissionsCatalog $catalog) {}

    /**
     * Reconcile `permissions` table with the catalog: create missing rows,
     * remove orphaned ones. Idempotent.
     *
     * @return array{created: int, removed: int, total: int}
     */
    public function sync(): array
    {
        $result = DB::transaction(function (): array {
            $desired = $this->catalog->allPermissions();
            $current = Permission::query()->pluck('name')->all();

            $toCreate = array_values(array_diff($desired, $current));
            foreach ($toCreate as $name) {
                Permission::create(['name' => $name, 'guard_name' => 'web']);
            }

            $toRemove = array_values(array_diff($current, $desired));
            if (! empty($toRemove)) {
                Permission::query()->whereIn('name', $toRemove)->delete();
            }

            return [
                'created' => count($toCreate),
                'removed' => count($toRemove),
                'total' => count($desired),
            ];
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $result;
    }

    /**
     * Sync the catalog and then grant each seeded core role its default
     * permissions. Safe to re-run — uses syncPermissions, which replaces.
     *
     * @return array{sync: array{created: int, removed: int, total: int}, grants: array<string, int>}
     */
    public function seedDefaults(): array
    {
        $syncResult = $this->sync();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $grants = [];

        foreach (self::DEFAULT_GRANTS as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role === null) {
                continue;
            }
            $role->syncPermissions($permissions);
            $grants[$roleName] = count($permissions);
        }

        return ['sync' => $syncResult, 'grants' => $grants];
    }
}
