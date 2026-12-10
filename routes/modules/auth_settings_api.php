<?php

use App\Http\Controllers\Auth\ApiAuthController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\BranchSettingsController;
use App\Http\Controllers\Settings\BusinessSettingsController;
use App\Http\Controllers\Settings\RolePermissionController;
use App\Http\Controllers\Settings\UserSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auth & Settings API Routes (TechNiPos)
|--------------------------------------------------------------------------
| Included inside routes/api.php (automatically prefixed with /api).
*/

Route::post('/auth/login', [ApiAuthController::class, 'login'])->name('api.auth.login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/auth/logout', [ApiAuthController::class, 'logout'])->name('api.auth.logout');
    Route::get('/auth/me', [ApiAuthController::class, 'me'])->name('api.auth.me');

    Route::patch('/settings/appearance', [AppearanceController::class, 'update'])
        ->name('api.settings.appearance.update');

    Route::middleware('permission:settings.manage')->group(function (): void {
        Route::get('/settings/business', [BusinessSettingsController::class, 'show'])
            ->name('api.settings.business.show');
        Route::match(['post', 'patch', 'put'], '/settings/business', [BusinessSettingsController::class, 'update'])
            ->name('api.settings.business.update');

        Route::get('/settings/branches', [BranchSettingsController::class, 'index'])
            ->name('api.settings.branches.index');
        Route::post('/settings/branches', [BranchSettingsController::class, 'store'])
            ->name('api.settings.branches.store');
        Route::put('/settings/branches/{branch}', [BranchSettingsController::class, 'update'])
            ->name('api.settings.branches.update');
        Route::patch('/settings/branches/{branch}/toggle', [BranchSettingsController::class, 'toggleActive'])
            ->name('api.settings.branches.toggle');
    });

    Route::middleware('permission:users.manage')->group(function (): void {
        Route::get('/settings/users', [UserSettingsController::class, 'index'])
            ->name('api.settings.users.index');
        Route::post('/settings/users', [UserSettingsController::class, 'store'])
            ->name('api.settings.users.store');
        Route::put('/settings/users/{user}', [UserSettingsController::class, 'update'])
            ->name('api.settings.users.update');
        Route::patch('/settings/users/{user}/toggle', [UserSettingsController::class, 'toggleActive'])
            ->name('api.settings.users.toggle');
        Route::patch('/settings/users/{user}/password', [UserSettingsController::class, 'resetPassword'])
            ->name('api.settings.users.password');

        Route::get('/settings/roles', [RolePermissionController::class, 'index'])
            ->name('api.settings.roles.index');
        Route::post('/settings/roles', [RolePermissionController::class, 'store'])
            ->name('api.settings.roles.store');
        Route::put('/settings/roles/{role}/permissions', [RolePermissionController::class, 'updatePermissions'])
            ->name('api.settings.roles.permissions.update');
    });

    Route::middleware('permission:audit.view')->group(function (): void {
        Route::get('/settings/audit', [AuditLogController::class, 'index'])
            ->name('api.settings.audit.index');
    });
});
