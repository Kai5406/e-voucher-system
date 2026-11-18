<?php

namespace App\Providers;

use App\Contracts\SmsGateway;
use App\Models\PersonalAccessToken;
use App\Services\Sms\LogSmsService;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\TenantPresenceVerifier;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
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

        // `exists:` and `unique:` rules look inside the current office only.
        $this->app->extend('validation.presence', fn ($verifier, $app) => new TenantPresenceVerifier($app['db']));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // A queued job works for the office that queued it. The office goes
        // into the job's payload and is set again when a worker runs it, then
        // put back, so a job run straight away (the sync queue) leaves the
        // caller's office as it was.
        Queue::createPayloadUsing(fn () => ['tenant_id' => Tenancy::id()]);

        // The database's own lock between offices, for web requests only.
        // Migrations, the queue, the scheduler and backups stay as the app's
        // login, which is not checked.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            $role = $event->connection->getConfig('row_security_role');

            if ($event->connection->getDriverName() === 'pgsql' && filled($role) && ! $this->app->runningInConsole()) {
                Tenancy::lockDatabase($event->connection, (string) $role);
            }
        });
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => Tenancy::enter($event->job->payload()['tenant_id'] ?? null));
        Event::listen(JobProcessed::class, fn () => Tenancy::leave());
        Event::listen(JobExceptionOccurred::class, fn () => Tenancy::leave());

        // One password policy for account creation, admin resets and
        // self-service changes alike. `min:8` with no other rule was weak for a
        // system that holds national IDs and authorises subsidy distribution.
        //
        // No `uncompromised()` check: it calls out to an external service, and
        // a district office on an intermittent link must still be able to
        // create an account for a new clerk.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Super-role: members of `admin` get every ability without explicit
        // permission grants. The matrix UI shows the admin column as locked.
        Gate::before(function ($user, string $ability) {
            return $user?->hasRole(PermissionsCatalog::SUPER_ROLE) ? true : null;
        });
    }
}
