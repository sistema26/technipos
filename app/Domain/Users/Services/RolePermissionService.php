<?php

namespace App\Domain\Users\Services;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionService
{
    /**
     * Human-readable Spanish metadata for every module & permission key.
     *
     * @var array<string, array{label: string, description: string}>
     */
    private const array MODULE_META = [
        'dashboard' => ['label' => 'Dashboard', 'description' => 'Indicadores y resumen operativo diario'],
        'sales' => ['label' => 'Ventas y POS', 'description' => 'Cobro en mostrador, descuentos, anulaciones y devoluciones'],
        'products' => ['label' => 'Productos y Catálogo', 'description' => 'Gestión de artículos, presentaciones y precios'],
        'inventory' => ['label' => 'Inventario', 'description' => 'Consulta de existencias y ajustes manuales'],
        'purchases' => ['label' => 'Compras', 'description' => 'Órdenes de compra y recepción de mercadería'],
        'suppliers' => ['label' => 'Proveedores', 'description' => 'Catálogo y contactos de proveedores'],
        'kardex' => ['label' => 'Kardex', 'description' => 'Trazabilidad histórica inmutable de movimientos'],
        'reports' => ['label' => 'Reportes', 'description' => 'Reportes operativos, márgenes de utilidad y exportación'],
        'cash' => ['label' => 'Caja y Arqueos', 'description' => 'Apertura, movimientos de efectivo y cierre de turno'],
        'users' => ['label' => 'Usuarios y Roles', 'description' => 'Administración de cuentas y permisos dinámicos'],
        'settings' => ['label' => 'Configuración', 'description' => 'Parámetros de negocio, moneda y sucursales'],
        'audit' => ['label' => 'Auditoría', 'description' => 'Bitácora inmutable de eventos críticos del sistema'],
    ];

    /**
     * @var array<string, array{label: string, description: string}>
     */
    private const array PERMISSION_META = [
        'dashboard.view' => ['label' => 'Ver dashboard completo', 'description' => 'KPIs completos de ventas, compras y alertas del negocio'],
        'dashboard.view_limited' => ['label' => 'Ver dashboard operativo', 'description' => 'Resumen de turno y acceso rápido al POS'],
        'sales.view' => ['label' => 'Ver historial de ventas', 'description' => 'Consultar comprobantes y detalle de ventas'],
        'sales.create' => ['label' => 'Registrar ventas (POS)', 'description' => 'Cobrar y confirmar ventas en el punto de venta'],
        'sales.discount' => ['label' => 'Aplicar descuentos', 'description' => 'Otorgar descuentos en líneas o total de venta'],
        'sales.void' => ['label' => 'Anular ventas', 'description' => 'Anular ventas confirmadas revirtiendo existencias en Kardex'],
        'sales.return' => ['label' => 'Registrar devoluciones', 'description' => 'Procesar devoluciones de clientes y reingreso de stock'],
        'products.view' => ['label' => 'Ver productos', 'description' => 'Consultar catálogo, códigos y existencias'],
        'products.create' => ['label' => 'Crear productos', 'description' => 'Registrar nuevos artículos, categorías y presentaciones'],
        'products.edit' => ['label' => 'Editar productos', 'description' => 'Modificar ficha, SKU, código de barras y estado'],
        'products.edit_price' => ['label' => 'Modificar precios y costos', 'description' => 'Actualizar precio de venta y costo de compra'],
        'inventory.view' => ['label' => 'Ver inventario', 'description' => 'Consultar saldos actuales y alertas de stock mínimo'],
        'inventory.adjust' => ['label' => 'Ajustar inventario', 'description' => 'Registrar entradas/salidas por ajuste con motivo'],
        'purchases.view' => ['label' => 'Ver compras', 'description' => 'Consultar órdenes de compra y recepciones'],
        'purchases.create' => ['label' => 'Crear compras', 'description' => 'Registrar nuevas órdenes de abastecimiento'],
        'purchases.receive' => ['label' => 'Recibir compras', 'description' => 'Confirmar ingreso de mercadería y actualizar costo promedio'],
        'suppliers.manage' => ['label' => 'Gestionar proveedores', 'description' => 'Crear y actualizar directorio de proveedores'],
        'kardex.view' => ['label' => 'Ver Kardex', 'description' => 'Consultar movimientos valorizados e historial por producto'],
        'reports.view' => ['label' => 'Ver reportes', 'description' => 'Acceder a reportes de ventas, inventario y cierres'],
        'reports.profit' => ['label' => 'Ver utilidad y márgenes', 'description' => 'Visualizar costos, márgenes y rentabilidad'],
        'reports.export' => ['label' => 'Exportar reportes', 'description' => 'Descargar reportes en CSV y PDF'],
        'cash.manage' => ['label' => 'Gestionar caja', 'description' => 'Abrir/cerrar sesiones de caja y registrar movimientos'],
        'users.manage' => ['label' => 'Gestionar usuarios y roles', 'description' => 'Crear cuentas, asignar roles y editar permisos'],
        'settings.manage' => ['label' => 'Gestionar negocio y sucursales', 'description' => 'Configurar moneda, tasa de cambio, logo y kioscos'],
        'audit.view' => ['label' => 'Ver bitácora de auditoría', 'description' => 'Inspeccionar cambios históricos y trazabilidad'],
    ];

    /**
     * @var array<string, array{label: string, description: string, is_system: bool}>
     */
    private const array ROLE_META = [
        'administrador' => [
            'label' => 'Administrador',
            'description' => 'Control total del negocio, usuarios, roles y parámetros fiscales.',
            'is_system' => true,
        ],
        'encargado' => [
            'label' => 'Encargado de Kiosco',
            'description' => 'Operación integral de ventas, inventario, compras, proveedores y caja.',
            'is_system' => true,
        ],
        'vendedor' => [
            'label' => 'Vendedor / Cajero',
            'description' => 'Atención en mostrador, cobro POS, consulta de existencias y turno de caja.',
            'is_system' => true,
        ],
        'supervisor' => [
            'label' => 'Supervisor / Auditor',
            'description' => 'Revisión de operaciones, anulaciones, rentabilidad, Kardex y auditoría.',
            'is_system' => true,
        ],
    ];

    /**
     * List all web-guard roles with their current permissions and business-scoped user counts.
     *
     * @return list<array<string, mixed>>
     */
    public function listRolesForBusiness(int $businessId): array
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->orderBy('id')
            ->get();

        $userCounts = User::query()
            ->where('business_id', $businessId)
            ->join('model_has_roles', function ($join): void {
                $join->on('users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.model_type', '=', User::class);
            })
            ->selectRaw('model_has_roles.role_id, COUNT(DISTINCT users.id) as total')
            ->groupBy('model_has_roles.role_id')
            ->pluck('total', 'role_id');

        return $roles->map(function (Role $role) use ($userCounts): array {
            $meta = self::ROLE_META[strtolower($role->name)] ?? [
                'label' => Str::title(str_replace(['_', '-'], ' ', $role->name)),
                'description' => 'Rol personalizado con permisos configurables.',
                'is_system' => false,
            ];

            return [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'is_system' => $meta['is_system'],
                'users_count' => (int) ($userCounts[$role->id] ?? 0),
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Return all web-guard permissions grouped by module with Spanish descriptions.
     *
     * @return list<array<string, mixed>>
     */
    public function listPermissionGroups(): array
    {
        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('id')
            ->get();

        $grouped = [];

        foreach ($permissions as $permission) {
            $moduleKey = Str::before($permission->name, '.');
            if ($moduleKey === $permission->name) {
                $moduleKey = 'general';
            }

            if (! isset($grouped[$moduleKey])) {
                $moduleMeta = self::MODULE_META[$moduleKey] ?? [
                    'label' => Str::title($moduleKey),
                    'description' => 'Permisos del módulo '.$moduleKey,
                ];

                $grouped[$moduleKey] = [
                    'key' => $moduleKey,
                    'label' => $moduleMeta['label'],
                    'description' => $moduleMeta['description'],
                    'permissions' => [],
                ];
            }

            $permMeta = self::PERMISSION_META[$permission->name] ?? [
                'label' => Str::title(str_replace(['.', '_'], ' ', $permission->name)),
                'description' => 'Permiso '.$permission->name,
            ];

            $grouped[$moduleKey]['permissions'][] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'label' => $permMeta['label'],
                'description' => $permMeta['description'],
            ];
        }

        return array_values($grouped);
    }

    /**
     * Create a custom role with dynamically selected permissions.
     *
     * @param  list<string>  $permissionNames
     */
    public function createRole(string $rawName, array $permissionNames, User $actor): Role
    {
        $normalized = Str::slug(trim($rawName), '_');

        if ($normalized === '') {
            throw ValidationException::withMessages([
                'name' => 'Ingrese un nombre de rol válido.',
            ]);
        }

        if (Role::query()->where('name', $normalized)->where('guard_name', 'web')->exists()) {
            throw ValidationException::withMessages([
                'name' => 'Ya existe un rol con ese identificador.',
            ]);
        }

        return DB::transaction(function () use ($normalized, $permissionNames, $actor): Role {
            $validPermissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', $permissionNames)
                ->pluck('name')
                ->sort()
                ->values()
                ->all();

            $role = Role::create([
                'name' => $normalized,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($validPermissions);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            AuditLogger::record(
                action: 'role.created',
                subject: $role,
                old: null,
                new: [
                    'role' => $role->name,
                    'permissions' => $validPermissions,
                ],
                user: $actor,
            );

            return $role->load('permissions:id,name');
        });
    }

    /**
     * Dynamically update permissions for any role, protecting the actor from self-lockout.
     *
     * @param  list<string>  $permissionNames
     */
    public function syncRolePermissions(Role $role, array $permissionNames, User $actor): Role
    {
        $validPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $permissionNames)
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        // Prevent the actor from locking themselves out of users.manage on their own sole managing role
        if ($actor->hasRole($role->name) && ! in_array('users.manage', $validPermissions, true)) {
            $hasOtherManagingRole = $actor->roles()
                ->whereKeyNot($role->id)
                ->whereHas('permissions', fn ($q) => $q->where('name', 'users.manage'))
                ->exists();

            if (! $hasOtherManagingRole) {
                throw ValidationException::withMessages([
                    'permissions' => 'No puede retirar el permiso "users.manage" de su propio rol activo para evitar perder acceso administrativo.',
                ]);
            }
        }

        return DB::transaction(function () use ($role, $validPermissions, $actor): Role {
            $oldPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

            $role->syncPermissions($validPermissions);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            AuditLogger::record(
                action: 'role.permissions_updated',
                subject: $role,
                old: [
                    'role' => $role->name,
                    'permissions' => $oldPermissions,
                ],
                new: [
                    'role' => $role->name,
                    'permissions' => $validPermissions,
                ],
                user: $actor,
            );

            return $role->refresh()->load('permissions:id,name');
        });
    }
}
