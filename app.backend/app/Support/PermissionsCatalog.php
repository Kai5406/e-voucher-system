<?php

namespace App\Support;

/**
 * Canonical permissions catalog. Edit this file to add or rename permissions;
 * then call `PermissionsService::sync()` (or the Sync button in the matrix UI)
 * to mirror it into the `permissions` table.
 *
 * Each "module" carries:
 *  - `view`    permission name used as the row's READ-ONLY state.
 *  - `update`  permission name used (with `view`) as the row's FULL state.
 *  - `actions` granular operations (validate, cancel, allocate, …) which the
 *              Action Permissions tab will manage in a follow-up pass.
 */
class PermissionsCatalog
{
    public const CORE_ROLES = ['admin', 'officer', 'dealer', 'mne'];

    public const SUPER_ROLE = 'admin';

    /**
     * @return array<int, array{
     *   key: string,
     *   label: string,
     *   view: string,
     *   update: string,
     *   actions: array<int, array{key: string, label: string}>
     * }>
     */
    public function modules(): array
    {
        return [
            [
                'key' => 'groups',
                'label' => 'Groups',
                'view' => 'groups.view',
                'update' => 'groups.update',
                'actions' => [
                    ['key' => 'groups.create', 'label' => 'Create groups'],
                    ['key' => 'groups.delete', 'label' => 'Delete groups'],
                    ['key' => 'groups.validate', 'label' => 'Validate groups'],
                    ['key' => 'groups.export', 'label' => 'Export groups to a file'],
                ],
            ],
            [
                'key' => 'farmers',
                'label' => 'Farmers',
                'view' => 'farmers.view',
                'update' => 'farmers.update',
                'actions' => [
                    ['key' => 'farmers.create', 'label' => 'Create farmers'],
                    ['key' => 'farmers.delete', 'label' => 'Delete farmers'],
                    ['key' => 'farmers.validate', 'label' => 'Validate / reject farmers'],
                    ['key' => 'farmers.export', 'label' => 'Export farmers to a file (names, IDs, phones)'],
                    ['key' => 'farmers.enrol_biometrics', 'label' => 'Capture fingerprints and the photograph'],
                    // Replacing or removing a finger already on file. A wrong
                    // recapture silently swaps whose fingerprint a voucher
                    // answers to, so no core role holds it: a system
                    // administrator does, and grants it on purpose.
                    ['key' => 'farmers.recapture_biometrics', 'label' => 'Recapture or remove a fingerprint already on file'],
                    // Granting a one-time permit to redo parts of a verified
                    // record from the phone or the desk. Admins by default.
                    ['key' => 'farmers.allow_recapture', 'label' => 'Allow a verified farmer to be recaptured'],

                    // Seeing a beneficiary's face is its own grant, separate
                    // from seeing their record. farmers.view covers a name, a
                    // village and a phone number — programme data. A
                    // photograph of a named person is not the same kind of
                    // thing, and the role that needs one does not
                    // automatically need the other.
                    ['key' => 'farmers.view_photo', 'label' => 'See beneficiary photographs'],

                    // Two separate grants for reading a template, because the
                    // two things somebody might want it for are not remotely
                    // the same size.
                    //
                    // verify_identity serves ONE beneficiary, named by an
                    // exact national ID, one finger at a time, audited every
                    // call. That is what a redemption counter needs: the
                    // template for the person standing in front of it.
                    ['key' => 'farmers.verify_identity', 'label' => 'Verify one beneficiary by fingerprint'],

                    // read_biometrics is the unrestricted version - templates
                    // in bulk, by list, for anybody. Nothing in the system
                    // serves it, no role is granted it, and a test keeps it
                    // that way. It exists so that the day somebody needs it,
                    // it is a deliberate decision with a code change and a
                    // review rather than a side effect.
                    ['key' => 'farmers.read_biometrics', 'label' => 'Read fingerprint templates in bulk'],
                ],
            ],
            [
                'key' => 'voucher_numbering',
                'label' => 'Voucher numbering',
                'view' => 'voucher_numbering.view',
                'update' => 'voucher_numbering.update',
                'actions' => [
                    // Changing the format for NEW numbers. Safe on its own:
                    // nothing already issued changes.
                    ['key' => 'voucher_numbering.set_format', 'label' => 'Change the number format'],

                    // Putting sequential numbers onto roster lines so a sheet
                    // can be printed. Additive - it fills blanks and leaves
                    // existing numbers alone.
                    ['key' => 'voucher_numbering.generate', 'label' => 'Generate numbers onto the roster'],

                    // Printing the per-FO sheet. Its own grant, separate from
                    // viewing it on screen, because the paper is the copy that
                    // can be lost, photographed or sold - and under the
                    // SEQUENTIAL format one sheet is a complete list of an
                    // FO's guessable codes. The screen copy cannot leave the
                    // building; the sheet is built to.
                    ['key' => 'voucher_numbering.print_sheet', 'label' => 'Print a voucher number sheet'],

                    // Renumbering vouchers that already exist. The dangerous
                    // one: codes already on sheets and in SMS messages stop
                    // being current. Its own grant, given to nobody by
                    // default, so an admin has to hand it out on purpose.
                    ['key' => 'voucher_numbering.recalibrate', 'label' => 'Renumber existing vouchers'],
                ],
            ],
            [
                'key' => 'seasons',
                'label' => 'Seasons',
                'view' => 'seasons.view',
                'update' => 'seasons.update',
                'actions' => [],
            ],
            [
                'key' => 'packages',
                'label' => 'Packages',
                'view' => 'packages.view',
                'update' => 'packages.update',
                'actions' => [],
            ],
            [
                'key' => 'vouchers',
                'label' => 'Vouchers',
                'view' => 'vouchers.view',
                'update' => 'vouchers.update',
                'actions' => [
                    ['key' => 'vouchers.allocate', 'label' => 'Allocate vouchers'],
                    ['key' => 'vouchers.cancel', 'label' => 'Cancel vouchers'],
                    ['key' => 'vouchers.reset_pin', 'label' => 'Send a member a new PIN'],
                    ['key' => 'vouchers.delete', 'label' => 'Delete vouchers'],
                    ['key' => 'vouchers.export', 'label' => 'Export vouchers to a file'],
                ],
            ],
            [
                'key' => 'dealers',
                'label' => 'Agro-dealers',
                'view' => 'dealers.view',
                'update' => 'dealers.update',
                'actions' => [
                    ['key' => 'dealers.export', 'label' => 'Export agro-dealers to a file'],
                ],
            ],
            [
                'key' => 'redemptions',
                'label' => 'Redemptions',
                'view' => 'redemptions.view',
                'update' => 'redemptions.update',
                'actions' => [
                    ['key' => 'redemptions.create', 'label' => 'Redeem vouchers'],

                    // Handing inputs over with NO second factor - no
                    // fingerprint, no ID card - on the strength of the
                    // dealer's word alone.
                    //
                    // This has to be possible. An entitled beneficiary who is
                    // present and cannot produce either factor must not be
                    // turned away by software, and somebody with authority has
                    // to be able to say yes.
                    //
                    // So it is its own grant, held by nobody by default, with
                    // a test keeping it that way. Every use needs a written
                    // reason, is flagged on the row and in the export, and is
                    // audited - because a pile of overrides from one shop is
                    // exactly the pattern this is built to make visible.
                    ['key' => 'redemptions.override_verification', 'label' => 'Hand over without a second factor'],
                    ['key' => 'redemptions.export', 'label' => 'Export redemptions to a file'],
                    // Using the Redemption Portal for any shop, picking the
                    // shop each time (PMU, November 2026: the system admin
                    // uses the portal). A dealer never needs it.
                    ['key' => 'redemptions.any_shop', 'label' => 'Redeem at any shop (pick the shop)'],
                ],
            ],
            [
                'key' => 'notifications',
                'label' => 'Notifications (SMS)',
                'view' => 'notifications.view',
                'update' => 'notifications.update',
                'actions' => [
                    ['key' => 'notifications.resend', 'label' => 'Retry / resend queued messages'],
                    ['key' => 'notifications.cancel', 'label' => 'Cancel queued messages'],
                    ['key' => 'notifications.templates', 'label' => 'Edit message templates'],
                    ['key' => 'notifications.export', 'label' => 'Export SMS log and outbox'],
                    ['key' => 'notifications.show_pins', 'label' => 'Show or hide PINs on the SMS log (log driver only)'],
                ],
            ],
            [
                'key' => 'users',
                'label' => 'Users',
                'view' => 'users.view',
                'update' => 'users.update',
                'actions' => [
                    ['key' => 'users.release_device', 'label' => 'Release a bound device'],
                ],
            ],
            [
                // The office's own look: its name line, colours and the
                // donor's logo on every page, PDF and email. Admins only by
                // default: it is what the donor sees of the programme.
                'key' => 'office',
                'label' => 'Office branding',
                'view' => 'office.view',
                'update' => 'office.update',
                'actions' => [],
            ],
            [
                'key' => 'roles',
                'label' => 'Roles & Permissions',
                'view' => 'roles.view',
                'update' => 'roles.update',
                'actions' => [],
            ],
            [
                'key' => 'dashboards',
                'label' => 'Dashboards',
                'view' => 'dashboards.view',
                'update' => 'dashboards.update',
                'actions' => [],
            ],
            [
                'key' => 'reports',
                'label' => 'Reports',
                'view' => 'reports.view',
                'update' => 'reports.update',
                'actions' => [],
            ],
            [
                'key' => 'audit',
                'label' => 'Audit log',
                'view' => 'audit.view',
                'update' => 'audit.update',
                'actions' => [
                    ['key' => 'audit.export', 'label' => 'Export audit trail'],
                ],
            ],
            [
                'key' => 'roster',
                'label' => 'Beneficiary roster (PMU list)',
                'view' => 'roster.view',
                'update' => 'roster.update',
                'actions' => [
                    ['key' => 'roster.import', 'label' => 'Import a PMU beneficiary list'],
                    ['key' => 'roster.match', 'label' => 'Bind a beneficiary to a roster row'],
                    ['key' => 'roster.export', 'label' => 'Export the roster and the cleaning worklist'],
                ],
            ],
            [
                'key' => 'locations',
                'label' => 'Admin units (regions, districts, EPAs, TAs, GVHs, villages, sections)',
                'view' => 'locations.view',
                'update' => 'locations.update',
                'actions' => [],
            ],
        ];
    }

    /**
     * Flat list of every permission name in the catalog.
     *
     * @return list<string>
     */
    public function allPermissions(): array
    {
        $names = [];
        foreach ($this->modules() as $module) {
            $names[] = $module['view'];
            $names[] = $module['update'];
            foreach ($module['actions'] as $action) {
                $names[] = $action['key'];
            }
        }

        return array_values(array_unique($names));
    }

    public function isCoreRole(string $name): bool
    {
        return in_array($name, self::CORE_ROLES, true);
    }
}
