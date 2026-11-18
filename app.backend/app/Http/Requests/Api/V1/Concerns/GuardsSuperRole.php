<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Models\User;
use App\Support\PermissionsCatalog;
use Illuminate\Validation\Validator;

/**
 * Keeps "manage users" from quietly meaning "become the superuser".
 *
 * The super-role short-circuits every gate via `Gate::before`, so granting it is
 * not an ordinary role assignment — it hands over the whole system. Nothing
 * stopped a holder of `users.update` from granting it to themselves, and the
 * permissions matrix lets an administrator delegate `users.update` to any role.
 * The escalation needed no bug: create a user, tick admin, sign in.
 *
 * Editing an existing administrator is the same hole by another door. Whoever
 * can set an account's email and password can sign in as that account, so only
 * an administrator may edit one.
 */
trait GuardsSuperRole
{
    protected function superRole(): string
    {
        return PermissionsCatalog::SUPER_ROLE;
    }

    protected function actorIsSuper(): bool
    {
        $actor = $this->user();

        return $actor instanceof User && $actor->hasRole($this->superRole());
    }

    /**
     * Reject an attempt to hand out the super-role from an account that does
     * not hold it.
     *
     * @param  User|null  $target  The account being edited, if this is an update.
     */
    protected function validateSuperRoleAssignment(Validator $validator, ?User $target = null): void
    {
        $super = $this->superRole();
        $roles = array_values((array) $this->input('roles', []));
        $granting = in_array($super, $roles, true);

        if ($granting && ! $this->actorIsSuper()) {
            $validator->errors()->add(
                'roles',
                'Only an administrator can grant the administrator role.',
            );

            return;
        }

        if ($target === null || ! $target->hasRole($super) || $granting) {
            return;
        }

        // From here the super-role is being REMOVED from an account that has it.

        // Locking yourself out mid-edit is a support call, not a security
        // decision. Another administrator can still demote you.
        if ($this->user()?->getKey() === $target->getKey()) {
            $validator->errors()->add(
                'roles',
                'You cannot remove your own administrator role. Ask another administrator to do it.',
            );

            return;
        }

        // Removing the last one leaves a system nobody can administer, and
        // there is no recovery path short of a database edit.
        if ($this->superRoleHolders() <= 1) {
            $validator->errors()->add(
                'roles',
                'This is the only administrator account. Promote another user first.',
            );
        }
    }

    protected function superRoleHolders(): int
    {
        return User::query()->inCurrentOffice()->role($this->superRole())->count();
    }
}
