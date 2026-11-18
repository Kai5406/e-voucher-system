<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OfficeResource;
use App\Http\Resources\UserResource;
use App\Models\PersonalAccessToken;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auditor;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Choosing the office to work in, after signing in.
 *
 * These routes need a sign-in but no office, so a person in two offices can
 * reach them before choosing. Switching later is the same call: the sign-in
 * moves to the other office, and from the next request everything the person
 * sees, and every role they hold, is that office's.
 */
class OfficeController extends Controller
{
    /** The offices this person can work in. */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return OfficeResource::collection($user->tenants()->where('is_active', true)->orderBy('name')->get());
    }

    public function choose(Request $request): UserResource|JsonResponse
    {
        $data = $request->validate(['office_id' => ['required', 'uuid']]);

        /** @var User $user */
        $user = $request->user();
        $office = $user->tenants()->where('is_active', true)->whereKey($data['office_id'])->first();

        if (! $office instanceof Tenant) {
            throw ValidationException::withMessages([
                'office_id' => 'You do not have access to this office.',
            ]);
        }

        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json(['message' => 'Sign in with a token to choose an office.'], 422);
        }

        $from = $token->tenant_id;
        $token->forceFill(['tenant_id' => $office->id])->save();

        Tenancy::set($office->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        Auditor::log($from === null ? 'auth.office_chosen' : 'auth.office_switched', $user, array_filter([
            'office' => $office->code,
            'from_office' => $from === null ? null : Tenant::query()->whereKey($from)->value('code'),
        ]), $user);

        return UserResource::make($user);
    }
}
