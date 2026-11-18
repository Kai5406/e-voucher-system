<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Support\Tenancy\Tenancy;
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
        // A fresh install has one office, made by the migration. Everything
        // seeded here belongs to it.
        Tenancy::runAs(Tenant::FOUNDING_ID, function (): void {
            $this->call(RoleAndAdminSeeder::class);
            $this->call(PermissionsSeeder::class);
            $this->call(AdminUnitsSeeder::class);
            $this->call(MessageTemplatesSeeder::class);
            $this->call(ProgrammeSeeder::class);
        });
    }
}
