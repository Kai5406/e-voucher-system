<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the office for a signed-in request.
 *
 * The office comes from the sign-in (the token). A token from before offices
 * existed, such as one held by a phone on the old app, has none: it then works
 * in the person's only office. A person in two offices with such a token must
 * sign in again and choose.
 *
 * The person must still belong to the office. Removing them from an office
 * locks them out of it at once, even with a live token.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $token = $user->currentAccessToken();
        $tenantId = $token instanceof PersonalAccessToken ? $token->tenant_id : null;

        if ($tenantId === null) {
            $offices = $user->tenants()->pluck('tenants.id');

            if ($offices->count() !== 1) {
                return response()->json([
                    'message' => $offices->isEmpty()
                        ? 'Your account is not in any office. Ask an administrator to add you.'
                        : 'Choose an office: sign out and sign in again.',
                    'code' => $offices->isEmpty() ? 'no_office' : 'choose_office',
                ], 409);
            }

            $tenantId = $offices->first();
        } elseif (! $user->worksIn($tenantId)) {
            return response()->json([
                'message' => 'You no longer have access to this office.',
                'code' => 'office_removed',
            ], 403);
        }

        Tenancy::set($tenantId);

        // Roles read before the office was set would be another office's.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }
}
