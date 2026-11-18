<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RoleAndAdminSeeder extends Seeder
{
    /**
     * Seed the system roles and the initial admin account.
     */
    public function run(): void
    {
        foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $email = (string) env('SEED_ADMIN_EMAIL', 'admin@e-voucher.gov.mw');
        $existing = User::query()->where('email', $email)->exists();

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => (string) env('SEED_ADMIN_NAME', 'System Admin'),
                'password' => $this->initialPassword(),
            ],
        );

        $admin->syncRoles(['admin']);

        // Seeders run without model events, so join the office by hand.
        $admin->tenants()->syncWithoutDetaching([Tenancy::id() ?? Tenant::FOUNDING_ID]);

        if (! $existing && $this->generatedPassword !== null) {
            $this->command?->warn('Generated an administrator password for '.$email.':');
            $this->command?->line('    '.$this->generatedPassword);
            $this->command?->warn('This is shown once. Sign in and change it.');
        }
    }

    private ?string $generatedPassword = null;

    /**
     * The starter administrator's password.
     *
     * A fixed default is fine on a developer's machine and indefensible on a
     * deployed one: the account name and password would be public knowledge in
     * this repository, on a system that authorises subsidy distribution. So the
     * convenience default is confined to local and testing, and any other
     * environment either supplies SEED_ADMIN_PASSWORD or gets a random one
     * printed once to the console.
     */
    private function initialPassword(): string
    {
        if ($configured = env('SEED_ADMIN_PASSWORD')) {
            return (string) $configured;
        }

        if (app()->environment('local', 'testing')) {
            return 'password';
        }

        return $this->generatedPassword = Str::password(20);
    }
}
