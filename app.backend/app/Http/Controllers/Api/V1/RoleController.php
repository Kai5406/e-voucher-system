<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SetRoleModuleLevelRequest;
use App\Http\Requests\Api\V1\StoreRoleRequest;
use App\Http\Requests\Api\V1\TogglePermissionRequest;
use App\Http\Requests\Api\V1\UpdateRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Auditor;
use App\Support\PermissionsCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function __construct(private readonly PermissionsCatalog $catalog) {}

    /**
     * List assignable role names (for user-management selects).
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Role::query()->inCurrentOffice()->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = Role::create([
            'name' => $request->validated('name'),
            'guard_name' => 'web',
        ]);

        Auditor::log('role.created', $role, ['name' => $role->name]);

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'is_core' => $this->catalog->isCoreRole($role->name),
                'is_super' => false,
                'permissions' => [],
            ],
        ], 201);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        if ($role->name === PermissionsCatalog::SUPER_ROLE) {
            throw ValidationException::withMessages([
                'name' => 'The admin super-role cannot be renamed.',
            ]);
        }

        $previous = $role->name;
        $role->name = $request->validated('name');
        $role->save();

        Auditor::log('role.renamed', $role, ['from' => $previous, 'to' => $role->name]);

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'is_core' => $this->catalog->isCoreRole($role->name),
                'is_super' => false,
                'permissions' => $role->permissions->pluck('name')->all(),
            ],
        ]);
    }

    public function destroy(Role $role): JsonResponse
    {
        if ($role->name === PermissionsCatalog::SUPER_ROLE) {
            throw ValidationException::withMessages([
                'name' => 'The admin super-role cannot be deleted.',
            ]);
        }

        $pivot = config('permission.table_names.model_has_roles', 'model_has_roles');
        $morphKey = config('permission.column_names.model_morph_key', 'model_id');
        $userCount = (int) DB::table($pivot)
            ->where('role_id', $role->id)
            ->where('model_type', User::class)
            ->distinct()
            ->count($morphKey);
        if ($userCount > 0) {
            $noun = $userCount === 1 ? 'user' : 'users';
            throw ValidationException::withMessages([
                'name' => "Cannot delete this role — {$userCount} {$noun} still assigned. Reassign them first.",
            ]);
        }

        Auditor::log('role.deleted', $role, ['name' => $role->name]);
        $role->delete();

        return response()->json(null, 204);
    }

    /**
     * Set this role's level for one module: NONE / READ / FULL.
     * Translates to syncing the module's view + update permission grants.
     */
    public function setLevel(SetRoleModuleLevelRequest $request, Role $role): JsonResponse
    {
        if ($role->name === PermissionsCatalog::SUPER_ROLE) {
            throw ValidationException::withMessages([
                'level' => 'The admin role is a super-role and always has full access.',
            ]);
        }

        $moduleKey = (string) $request->validated('module');
        $level = (string) $request->validated('level');

        $module = collect($this->catalog->modules())->firstWhere('key', $moduleKey);
        if ($module === null) {
            throw ValidationException::withMessages(['module' => 'Unknown module.']);
        }

        $view = $module['view'];
        $update = $module['update'];

        $current = $role->permissions->pluck('name')->reject(
            fn (string $name) => $name === $view || $name === $update,
        )->values();

        if ($level === 'READ') {
            $current->push($view);
        } elseif ($level === 'FULL') {
            $current->push($view, $update);
        }

        $role->syncPermissions($current->all());

        Auditor::log('role.module_level_set', $role, [
            'module' => $moduleKey,
            'level' => $level,
        ]);

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'is_core' => $this->catalog->isCoreRole($role->name),
                'is_super' => false,
                'permissions' => $role->fresh()->permissions->pluck('name')->all(),
            ],
        ]);
    }

    /**
     * Grant or revoke a single permission for this role. Used by the
     * Action Permissions tab for fine-grained operations like
     * `farmers.validate` or `vouchers.allocate`.
     */
    public function togglePermission(TogglePermissionRequest $request, Role $role): JsonResponse
    {
        if ($role->name === PermissionsCatalog::SUPER_ROLE) {
            throw ValidationException::withMessages([
                'permission' => 'The admin role is a super-role and always has every permission.',
            ]);
        }

        $permission = (string) $request->validated('permission');
        $granted = (bool) $request->validated('granted');

        if ($granted) {
            $role->givePermissionTo($permission);
        } else {
            $role->revokePermissionTo($permission);
        }

        Auditor::log('role.permission_toggled', $role, [
            'permission' => $permission,
            'granted' => $granted,
        ]);

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'is_core' => $this->catalog->isCoreRole($role->name),
                'is_super' => false,
                'permissions' => $role->fresh()->permissions->pluck('name')->all(),
            ],
        ]);
    }
}
