<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Support\PermissionsCatalog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Super-role: members of `admin` get every ability without explicit
        // permission grants. The matrix UI shows the admin column as locked.
        Gate::before(function ($user, string $ability) {
            return $user?->hasRole(PermissionsCatalog::SUPER_ROLE) ? true : null;
        });
    }
}
