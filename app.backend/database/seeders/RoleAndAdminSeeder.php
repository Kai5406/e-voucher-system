<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class RoleAndAdminSeeder extends Seeder
{
    /**
     * Seed the system roles and the initial admin account.
     */
    public function run(): void
    {
        foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $admin = User::firstOrCreate(
            ['email' => 'admin@e-voucher.gov.mw'],
            ['name' => 'System Admin', 'password' => 'password'],
        );

        $admin->syncRoles(['admin']);
    }
}
