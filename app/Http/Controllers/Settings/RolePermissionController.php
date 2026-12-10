<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\RolePermissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreRoleRequest;
use App\Http\Requests\Settings\UpdateRolePermissionsRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class RolePermissionController extends Controller
{
    public function __construct(
        private readonly RolePermissionService $rolePermissionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->is_active && $actor->can('users.manage'), 403);

        return response()->json([
            'roles' => $this->rolePermissionService->listRolesForBusiness((int) $actor->business_id),
            'permission_groups' => $this->rolePermissionService->listPermissionGroups(),
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $role = $this->rolePermissionService->createRole(
            rawName: (string) $request->validated('name'),
            permissionNames: $request->validated('permissions', []),
            actor: $actor,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Rol {$role->name} creado correctamente.",
                'role' => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
                ],
            ], 201);
        }

        return back()->with('success', "Rol \"{$role->name}\" creado correctamente.");
    }

    public function updatePermissions(UpdateRolePermissionsRequest $request, Role $role): RedirectResponse|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($role->guard_name === 'web', 404);

        $updated = $this->rolePermissionService->syncRolePermissions(
            role: $role,
            permissionNames: $request->validated('permissions', []),
            actor: $actor,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Permisos del rol {$updated->name} actualizados correctamente.",
                'role' => [
                    'id' => $updated->id,
                    'name' => $updated->name,
                    'permissions' => $updated->permissions->pluck('name')->sort()->values()->all(),
                ],
            ]);
        }

        return back()->with('success', "Permisos del rol \"{$updated->name}\" actualizados correctamente.");
    }
}
