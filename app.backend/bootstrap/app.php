<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // This app is deployed behind a TLS terminator it does not own — the
        // ministry's nginx, which holds the certificate for the public name
        // and forwards over plain HTTP on the loopback. Without this, every
        // URL the app writes down says http://, and three of those matter:
        // the SMS delivery webhook the carrier posts back to, the links in
        // sign-in emails, and the secure flag on the session cookie.
        //
        // Trusting every proxy is safe here and only here, because the
        // container's port is published on 127.0.0.1 only. Nothing but that
        // nginx can reach it, so there is no untrusted hop to spoof the
        // header. Publish the port on a public interface and this becomes
        // wrong — the two settings belong together.
        $middleware->trustProxies(at: '*');

        $middleware->api(append: [
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // The outbox's guaranteed delivery path. Latency-sensitive messages are
        // also pushed to a queue worker the moment they are queued, but this
        // sweep is what makes delivery certain when no worker is running — and
        // what retries everything that failed.
        //
        // withoutOverlapping() keeps a slow run from stacking; the claim in
        // OutboxService makes a double-send impossible even if it did.
        $schedule->command('outbox:process')
            ->everyMinute()
            ->withoutOverlapping()
            ->runInBackground();

        // Tokens now expire, so the table accumulates dead rows — one per
        // sign-in, per user, forever. Expired tokens are already refused by
        // Sanctum; this just stops the table growing without bound.
        $schedule->command('sanctum:prune-expired --hours=24')
            ->daily();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
