<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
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
            // Exports carry every beneficiary's name, ID and phone, so they
            // are their own grants now and are not part of reading a list.
            'farmers.export', 'groups.export', 'vouchers.export', 'redemptions.export', 'dealers.export',
            // Capturing a fingerprint is the enumerator's job, and so is
            // checking that an enrolment actually works - an officer who
            // cannot verify what they just captured finds out at the counter,
            // weeks later, with the beneficiary standing there.
            //
            // farmers.read_biometrics, the bulk read, is granted to no role
            // here or below.
            'farmers.enrol_biometrics',
            'farmers.verify_identity',
            // The officer takes the photograph, so they can see the one they
            // took — otherwise they cannot tell a good capture from a bad one
            // until somebody at a counter cannot use it.
            'farmers.view_photo',
            'seasons.view',
            'packages.view',
            'vouchers.view',
            // A member who lost their PIN, or whose phone changed, goes to
            // their extension officer. The new PIN goes only to the phone on
            // file, and the fingerprint is still the main check.
            'vouchers.reset_pin',
            // An officer sees which format is in use, because it changes what
            // they tell a beneficiary about their number. They cannot change
            // it, generate numbers or renumber anything.
            'voucher_numbering.view',
            // The officer is the person who carries the sheet to the village,
            // so they print it. NOT granted to dealer: a dealer holding every
            // number in an FO is the exact shape of the fraud the second
            // factor at the counter exists to catch, and there is no reason to
            // hand them the list as well. NOT granted to mne either - an
            // observer reads the print history, not the codes.
            'voucher_numbering.print_sheet',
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
            // The dealer IS the redemption counter. Verifying that the person
            // collecting fertiliser is the person entitled to it is the single
            // most important thing they do, and it is the reason this
            // permission exists.
            'farmers.verify_identity',
            'locations.view',
        ],
        'mne' => [
            'groups.view',
            'farmers.view',
            // An observer verifying that an enrolment is a real person needs
            // to be able to look at the photograph. That is most of what the
            // photograph is for.
            'farmers.view_photo',
            'voucher_numbering.view',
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
            // An observer's work is reading the data outside the console.
            'farmers.export', 'groups.export', 'vouchers.export', 'redemptions.export', 'dealers.export',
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

        // The boot script runs this with no office: each office's core roles
        // get their defaults. A role belongs to one office, so each office is
        // granted on its own roles only.
        $offices = Tenancy::id() !== null ? [Tenancy::id()] : Tenant::query()->pluck('id')->all();
        $grants = [];

        foreach ($offices as $office) {
            Tenancy::runAs($office, function () use (&$grants): void {
                foreach (self::DEFAULT_GRANTS as $roleName => $permissions) {
                    $role = Role::query()->inCurrentOffice()->where('name', $roleName)->where('guard_name', 'web')->first();
                    if ($role === null) {
                        continue;
                    }
                    $role->syncPermissions($permissions);
                    $grants[$roleName] = count($permissions);
                }
            });
        }

        return ['sync' => $syncResult, 'grants' => $grants];
    }

    /**
     * Make the core roles in the current office, with their default grants.
     * For a new office; an office that has them already is left as it is.
     */
    public function seedOfficeRoles(): void
    {
        Tenancy::idOrFail();

        foreach ([PermissionsCatalog::SUPER_ROLE, ...array_keys(self::DEFAULT_GRANTS)] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        $this->seedDefaults();
    }
}
