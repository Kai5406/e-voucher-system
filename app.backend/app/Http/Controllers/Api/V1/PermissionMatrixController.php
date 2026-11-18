<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PermissionMatrixController extends Controller
{
    public function __construct(
        private readonly PermissionsCatalog $catalog,
        private readonly PermissionsService $permissions,
    ) {}

    /**
     * Single payload powering the Roles & Permissions matrix page:
     * the catalog of modules + every role with its current permission set.
     *
     * The super-role (`admin`) is reported as holding every permission so
     * the UI shows its column as fully populated and locked.
     */
    public function index(): JsonResponse
    {
        $allPermissions = $this->catalog->allPermissions();

        // Count users per role via the pivot table; Spatie's Role::users()
        // morph relation isn't safe with withCount() in every environment.
        $pivot = config('permission.table_names.model_has_roles', 'model_has_roles');
        $morphKey = config('permission.column_names.model_morph_key', 'model_id');
        $userCounts = DB::table($pivot)
            ->where('model_type', User::class)
            ->select('role_id', DB::raw('COUNT(DISTINCT '.$morphKey.') as c'))
            ->groupBy('role_id')
            ->pluck('c', 'role_id');

        $roles = Role::query()->inCurrentOffice()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(function (Role $role) use ($allPermissions, $userCounts): array {
                $isSuper = $role->name === PermissionsCatalog::SUPER_ROLE;

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'is_core' => $this->catalog->isCoreRole($role->name),
                    'is_super' => $isSuper,
                    'users_count' => (int) ($userCounts[$role->id] ?? 0),
                    'permissions' => $isSuper
                        ? $allPermissions
                        : $role->permissions->pluck('name')->values()->all(),
                ];
            })
            ->values();

        return response()->json([
            'data' => [
                'modules' => $this->catalog->modules(),
                'roles' => $roles,
            ],
        ]);
    }

    /**
     * Reconcile the permissions table with the catalog.
     */
    public function sync(): JsonResponse
    {
        return response()->json(['data' => $this->permissions->sync()]);
    }
}
