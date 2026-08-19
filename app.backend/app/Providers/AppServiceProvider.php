<?php

namespace App\Providers;

use App\Contracts\SmsGateway;
use App\Models\PersonalAccessToken;
use App\Services\Sms\LogSmsService;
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
        // Resolve the active SMS gateway from config('sms.gateway') via the
        // config('sms.drivers') registry, so switching one env var swaps the
        // gateway platform-wide without touching a single caller.
        //
        // An unrecognised slug falls back to the log driver rather than the
        // first real gateway: a typo in SMS_GATEWAY should cost nothing and
        // leave a trail, not quietly bill messages through the wrong provider.
        $this->app->bind(SmsGateway::class, function ($app): SmsGateway {
            $drivers = config('sms.drivers', []);
            $class = $drivers[config('sms.gateway')] ?? LogSmsService::class;

            return $app->make($class);
        });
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
