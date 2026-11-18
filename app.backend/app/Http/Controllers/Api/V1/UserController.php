<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\OfficeResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auditor;
use App\Services\Auth\DeviceBindingService;
use App\Services\TenantService;
use App\Services\UserService;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $users,
        private readonly DeviceBindingService $devices,
        private readonly TenantService $offices,
    ) {}

    /**
     * Release the device bound to a user so a replacement handset can claim
     * the account.
     *
     * Handsets are lost, stolen, and replaced constantly in the field. Without
     * this the only route back for a clerk is a direct database edit, which is
     * how binding controls quietly stop being used at all. Token revocation is
     * part of the release rather than a separate step: the commonest reason to
     * call this is a stolen phone, and that phone is holding a live session.
     */
    public function releaseDevice(Request $request, User $user): JsonResponse
    {
        if ($user->device_id === null) {
            return response()->json(['message' => 'This user has no device bound.'], 422);
        }

        $this->devices->unbind($user, $request->user(), $request->input('reason'));

        return response()->json([
            'message' => 'Device released. The user will be asked to verify on their next sign-in.',
        ]);
    }

    /**
     * Paginated, filterable index. `?all=1` returns every row.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()->inCurrentOffice()->with('roles');

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('name', $op, $like)
                    ->orWhere('email', $op, $like);
            });
        }

        if ($role = $request->query('role')) {
            // Spatie's role() scope filters by role name on the model_has_roles pivot.
            $query->role($role);
        }

        if ($userType = $request->query('user_type')) {
            $query->where('user_type', $userType);
        }

        // Filter to users who can perform a specific ability — used by pickers
        // like "Linked user" on the agro-dealer form, which needs the set of
        // users that could actually redeem vouchers (any role with the
        // `redemptions.create` grant, not a hard-coded role name).
        //
        // Honours the Gate::before super-role shortcut: admins implicitly hold
        // every ability without a DB grant, so they belong in the result set.
        if ($permission = $request->query('permission')) {
            $query->where(function ($q) use ($permission) {
                $q->permission($permission)
                    ->orWhereHas('roles', fn ($r) => $r->where('name', PermissionsCatalog::SUPER_ROLE));
            });
        }

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['created_at', 'name', 'email'];
        if (in_array($column, $allowedSorts, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->latest();
        }

        if ($request->boolean('all')) {
            return UserResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return UserResource::collection($query->paginate($perPage));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $user = $this->users->create($request->validated());
            $this->syncOffices($request, $user);

            return $user;
        });

        return UserResource::make($user->load('roles'))
            ->response()
            ->setStatusCode(201);
    }

    /** The offices the person editing can give access to, for the form. */
    public function officeOptions(Request $request): AnonymousResourceCollection
    {
        return OfficeResource::collection($this->offices->grantableOffices($request->user()));
    }

    /** Only when the form sent the field: an older client leaves offices alone. */
    private function syncOffices(Request $request, User $user): void
    {
        if ($request->has('offices')) {
            $this->offices->syncOffices(
                $user,
                array_values($request->validated('offices')),
                $request->user(),
                array_values($request->validated('roles') ?? []),
            );
        }
    }

    public function show(User $user): UserResource
    {
        return UserResource::make($user->load('roles'));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $updated = DB::transaction(function () use ($request, $user): User {
            $updated = $this->users->update($user, $request->validated());
            $this->syncOffices($request, $updated);

            return $updated;
        });

        return UserResource::make($updated->load('roles'));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $super = PermissionsCatalog::SUPER_ROLE;
        $actor = $request->user();

        // Deleting yourself ends your own session mid-request and cannot be
        // undone; it is never what someone meant to click.
        if ($actor?->getKey() === $user->getKey()) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        // Same reasoning as editing one: an administrator is only removable by
        // another administrator.
        if ($user->hasRole($super) && ! $actor?->hasRole($super)) {
            return response()->json([
                'message' => 'Only an administrator can delete an administrator account.',
            ], 403);
        }

        // And never the last one — there is no recovery from a system with no
        // administrator short of editing the database by hand.
        if ($user->hasRole($super) && User::query()->inCurrentOffice()->role($super)->count() <= 1) {
            return response()->json([
                'message' => 'This is the only administrator account. Promote another user first.',
            ], 422);
        }

        // Someone who also works in another office is only taken out of this
        // one. Deleting the account would lock them out of the other office,
        // which this office has no say over.
        if (Tenancy::id() !== null && $user->tenants()->count() > 1) {
            $user->tenants()->detach(Tenancy::id());
            Auditor::log('user.removed_from_office', $user, ['email' => $user->email]);

            return response()->json(null, 204);
        }

        $this->users->delete($user);

        return response()->json(null, 204);
    }
}
