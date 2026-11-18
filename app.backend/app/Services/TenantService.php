<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\MessageTemplateService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opening an office, and giving people access to it.
 */
class TenantService
{
    public function __construct(
        private readonly PermissionsService $permissions,
        private readonly MessageTemplateService $templates,
    ) {}

    /**
     * A new, empty office: its own core roles with their default grants, and
     * its own copy of the SMS wording to edit. No farmers, no season, no
     * settings: those are the office's to set up.
     *
     * @param  array<string, mixed>|null  $brand
     */
    public function create(string $code, string $name, ?array $brand = null): Tenant
    {
        $code = strtolower(trim($code));

        if (Tenant::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => "An office with the code '{$code}' exists already."]);
        }

        return DB::transaction(function () use ($code, $name, $brand): Tenant {
            $office = Tenant::query()->create([
                'code' => $code,
                'name' => $name,
                'brand' => $brand,
                'is_active' => true,
            ]);

            Tenancy::runAs($office->id, function (): void {
                $this->permissions->seedOfficeRoles();
                $this->templates->sync();
            });

            Auditor::log('office.created', $office, ['code' => $code, 'name' => $name]);

            return $office;
        });
    }

    /**
     * The offices someone may give a person access to, or take it from: those
     * they work in and manage people in. Offices they are not in are not
     * theirs to change, and are not shown to them.
     *
     * @return Collection<int, Tenant>
     */
    public function grantableOffices(User $actor): Collection
    {
        return $actor->tenants()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Tenant $office): bool => Tenancy::runAs($office->id, function () use ($actor): bool {
                // A fresh copy: roles are read per office, never from a cache
                // filled while working in another one.
                return User::query()->find($actor->id)?->can('users.update') ?? false;
            }))
            ->values();
    }

    /**
     * Set which offices a person can work in, from the user form.
     *
     * Only the offices the actor can grant are changed. The others stay as
     * they are, so an ILSA admin saving a form can never take a person out of
     * IFAD. A person added to an office gets the roles they were given here,
     * where that office has roles of the same names; taken out of an office,
     * they lose their roles in it.
     *
     * @param  list<string>  $requested  office ids ticked on the form
     * @param  list<string>  $roles  role names given on the form
     */
    public function syncOffices(User $user, array $requested, User $actor, array $roles): void
    {
        $allowed = $this->grantableOffices($actor)->pluck('id')->all();

        if (array_diff($requested, $allowed) !== []) {
            throw ValidationException::withMessages(['offices' => 'You can only give access to offices where you manage people.']);
        }

        $current = $user->tenants()->pluck('tenants.id')->all();
        $final = array_values(array_unique([...array_diff($current, $allowed), ...$requested]));

        if ($final === []) {
            throw ValidationException::withMessages(['offices' => 'A person needs at least one office.']);
        }

        $added = array_values(array_diff($final, $current));
        $removed = array_values(array_diff($current, $final));

        foreach ($added as $officeId) {
            $user->tenants()->syncWithoutDetaching([$officeId]);
            Tenancy::runAs($officeId, function () use ($user, $roles): void {
                $names = Role::query()->inCurrentOffice()->whereIn('name', $roles)->pluck('name')->all();
                $user->unsetRelation('roles')->syncRoles($names);
            });
        }

        foreach ($removed as $officeId) {
            Tenancy::runAs($officeId, fn () => $user->unsetRelation('roles')->syncRoles([]));
            $user->tenants()->detach($officeId);
        }

        $user->unsetRelation('roles');

        if ($added !== [] || $removed !== []) {
            $codes = fn (array $ids): array => Tenant::query()->whereKey($ids)->pluck('code')->sort()->values()->all();
            Auditor::log('user.offices_changed', $user, array_filter([
                'added' => $codes($added),
                'removed' => $codes($removed),
            ]));
        }
    }

    /**
     * Let a person work in an office, with roles in it. Their roles in any
     * other office are not touched.
     *
     * @param  list<string>  $roles
     */
    public function addUser(Tenant $office, User $user, array $roles): void
    {
        Tenancy::runAs($office->id, function () use ($office, $user, $roles): void {
            foreach ($roles as $role) {
                if (! Role::query()->inCurrentOffice()->where('name', $role)->exists()) {
                    throw ValidationException::withMessages(['roles' => "The office {$office->code} has no role '{$role}'."]);
                }
            }

            $user->tenants()->syncWithoutDetaching([$office->id]);
            $user->unsetRelation('roles');
            $user->syncRoles($roles);

            Auditor::log('user.added_to_office', $user, ['office' => $office->code, 'roles' => $roles]);
        });
    }
}
