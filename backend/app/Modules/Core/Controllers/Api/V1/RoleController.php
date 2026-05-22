<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends ApiController
{
    public function index(): JsonResponse
    {
        $roles = Role::with('permissions')
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'has_financial_access' => (bool) $role->has_financial_access,
                'permissions_count' => $role->permissions->count(),
                'permissions' => $role->permissions->pluck('name'),
            ]);

        return $this->success($roles);
    }

    public function permissionMatrix(): JsonResponse
    {
        $permissions = Permission::where('guard_name', 'web')
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module');

        $roles = Role::where('guard_name', 'web')->with('permissions')->get();

        return $this->success([
            'modules' => $permissions,
            'roles' => $roles->map(fn (Role $r) => [
                'name' => $r->name,
                'permissions' => $r->permissions->pluck('name'),
            ]),
        ]);
    }

    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        $validated = $request->validate([
            'permissions' => 'required|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $role->syncPermissions($validated['permissions']);

        return $this->success([
            'role' => $role->name,
            'permissions' => $role->permissions->pluck('name'),
        ], 'Permissions updated');
    }
}
