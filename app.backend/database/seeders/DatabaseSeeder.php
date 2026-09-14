<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleAndAdminSeeder::class);
        $this->call(PermissionsSeeder::class);
        $this->call(AdminUnitsSeeder::class);
        $this->call(MessageTemplatesSeeder::class);
        $this->call(ProgrammeSeeder::class);
    }
}
