<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * Create a user and assign its roles.
     *
     * @param  array{name: string, email: string, password: string, roles: array<int, string>}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $user->syncRoles($data['roles']);

            return $user;
        });
    }

    /**
     * Update a user; password is replaced only when provided.
     *
     * @param  array{name: string, email: string, roles: array<int, string>, password?: string|null}  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }

            $user->save();
            $user->syncRoles($data['roles']);

            return $user;
        });
    }

    public function delete(User $user): void
    {
        $user->delete();
    }
}
