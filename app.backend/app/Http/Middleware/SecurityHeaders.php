<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline response headers for the API.
 *
 * Small but not cosmetic. `nosniff` stops a browser deciding that a JSON error
 * body containing attacker-supplied text is really HTML and running it;
 * `DENY` keeps any response out of a frame on someone else's page; and the
 * no-store rule matters most — API responses here carry national IDs, farmer
 * rosters and voucher codes, and a shared or kiosk browser should not keep them
 * on disk after the officer walks away.
 *
 * The SPA's own static assets are served by nginx, which sets its own caching;
 * this applies to API responses only.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Nothing here is a browsing context, so every powerful feature is off.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');

        // Streamed downloads (CSV, PDF) already set their own cache policy.
        if (! $response->headers->has('Cache-Control')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
