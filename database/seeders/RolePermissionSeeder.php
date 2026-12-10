<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public const array PERMISSIONS = [
        'dashboard.view',
        'dashboard.view_limited',
        'sales.view',
        'sales.create',
        'sales.discount',
        'sales.void',
        'sales.return',
        'products.view',
        'products.create',
        'products.edit',
        'products.edit_price',
        'inventory.view',
        'inventory.adjust',
        'purchases.view',
        'purchases.create',
        'purchases.receive',
        'suppliers.manage',
        'kardex.view',
        'reports.view',
        'reports.profit',
        'reports.export',
        'cash.manage',
        'users.manage',
        'settings.manage',
        'audit.view',
    ];

    public const array ROLE_PERMISSIONS = [
        'administrador' => self::PERMISSIONS,
        'encargado' => [
            'dashboard.view',
            'sales.view',
            'sales.create',
            'sales.discount',
            'sales.void',
            'sales.return',
            'products.view',
            'products.create',
            'products.edit',
            'products.edit_price',
            'inventory.view',
            'inventory.adjust',
            'purchases.view',
            'purchases.create',
            'purchases.receive',
            'suppliers.manage',
            'kardex.view',
            'reports.view',
            'reports.export',
            'cash.manage',
        ],
        'vendedor' => [
            'dashboard.view_limited',
            'sales.view',
            'sales.create',
            'products.view',
            'inventory.view',
            'cash.manage',
        ],
        'supervisor' => [
            'dashboard.view',
            'sales.view',
            'sales.void',
            'sales.return',
            'products.view',
            'inventory.view',
            'purchases.view',
            'kardex.view',
            'reports.view',
            'reports.profit',
            'reports.export',
            'audit.view',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
