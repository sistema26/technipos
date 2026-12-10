<?php

use App\Http\Controllers\Auth\ActiveBranchController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\BranchSettingsController;
use App\Http\Controllers\Settings\BusinessSettingsController;
use App\Http\Controllers\Settings\RolePermissionController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\UserSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auth & Settings Web Routes (TechNiPos)
|--------------------------------------------------------------------------
| Included by routes/web.php during Wave 4 integration.
*/

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/branch/switch', [ActiveBranchController::class, 'store'])->name('branch.switch');

    // Settings hub & user appearance (accessible to any authenticated user)
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::patch('/settings/appearance', [AppearanceController::class, 'update'])
        ->name('settings.appearance.update');

    // Business & Branches administration (settings.manage)
    Route::middleware('permission:settings.manage')->group(function (): void {
        Route::match(['post', 'patch', 'put'], '/settings/business', [BusinessSettingsController::class, 'update'])
            ->name('settings.business.update');

        Route::post('/settings/branches', [BranchSettingsController::class, 'store'])
            ->name('settings.branches.store');
        Route::put('/settings/branches/{branch}', [BranchSettingsController::class, 'update'])
            ->name('settings.branches.update');
        Route::patch('/settings/branches/{branch}/toggle', [BranchSettingsController::class, 'toggleActive'])
            ->name('settings.branches.toggle');
    });

    // Users & Dynamic Roles/Permissions administration (users.manage)
    Route::middleware('permission:users.manage')->group(function (): void {
        Route::post('/settings/users', [UserSettingsController::class, 'store'])
            ->name('settings.users.store');
        Route::put('/settings/users/{user}', [UserSettingsController::class, 'update'])
            ->name('settings.users.update');
        Route::patch('/settings/users/{user}/toggle', [UserSettingsController::class, 'toggleActive'])
            ->name('settings.users.toggle');
        Route::patch('/settings/users/{user}/password', [UserSettingsController::class, 'resetPassword'])
            ->name('settings.users.password');

        Route::post('/settings/roles', [RolePermissionController::class, 'store'])
            ->name('settings.roles.store');
        Route::put('/settings/roles/{role}/permissions', [RolePermissionController::class, 'updatePermissions'])
            ->name('settings.roles.permissions.update');
    });

    // Audit log JSON endpoint for web clients (audit.view)
    Route::middleware('permission:audit.view')->group(function (): void {
        Route::get('/settings/audit', [AuditLogController::class, 'index'])
            ->name('settings.audit.index');
    });
});
