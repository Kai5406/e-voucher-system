<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * Create a user and assign its roles.
     *
     * @param  array{name: string, email: string, password: string, user_type: string, roles: array<int, string>}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'user_type' => $data['user_type'],
                'working_district_id' => $data['working_district_id'] ?? null,
            ]);

            $user->syncRoles($data['roles']);

            Auditor::log('user.created', $user, [
                'email' => $user->email,
                'user_type' => $user->user_type,
                'roles' => array_values($data['roles']),
            ]);

            return $user;
        });
    }

    /**
     * Update a user; password is replaced only when provided.
     *
     * @param  array{name: string, email: string, user_type: string, roles: array<int, string>, password?: string|null}  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $rolesBefore = $user->getRoleNames()->all();

            Auditor::track($user);
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'user_type' => $data['user_type'],
            ]);

            // Only when the form sent it, so an older client that does not
            // know the field cannot clear it by leaving it out.
            if (array_key_exists('working_district_id', $data)) {
                $user->working_district_id = $data['working_district_id'];
            }

            $passwordReset = ! empty($data['password']);

            if ($passwordReset) {
                $user->password = $data['password'];
            }

            $user->save();

            // An administrator resetting somebody's password is almost always
            // responding to a compromise or a departure. Every token that
            // account holds goes with the old password — unlike a self-service
            // change, there is no session here worth preserving.
            if ($passwordReset) {
                $user->tokens()->delete();
                Auditor::log('user.sessions_revoked', $user, ['reason' => 'password_reset']);
            }

            Auditor::logChange('user.updated', $user);

            $user->syncRoles($data['roles']);
            $rolesAfter = $user->getRoleNames()->all();
            if ($rolesBefore != $rolesAfter) {
                Auditor::log('user.roles_changed', $user, [
                    'changes' => [
                        'roles' => ['old' => $rolesBefore, 'new' => $rolesAfter],
                    ],
                ]);
            }

            return $user;
        });
    }

    public function delete(User $user): void
    {
        Auditor::log('user.deleted', $user, [
            'email' => $user->email,
            'name' => $user->name,
        ]);
        $user->delete();
    }
}
