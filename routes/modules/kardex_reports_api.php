<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KardexController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'apiIndex'])
        ->middleware('permission:dashboard.view|dashboard.view_limited')
        ->name('api.dashboard');

    Route::get('/kardex', [KardexController::class, 'apiIndex'])
        ->middleware('permission:kardex.view')
        ->name('api.kardex.index');

    Route::get('/reports/sales', [ReportController::class, 'apiSales'])
        ->middleware('permission:reports.view')
        ->name('api.reports.sales');

    Route::get('/reports/inventory', [ReportController::class, 'apiInventory'])
        ->middleware('permission:reports.view')
        ->name('api.reports.inventory');

    Route::get('/reports/{type}', [ReportController::class, 'apiShow'])
        ->middleware('permission:reports.view')
        ->name('api.reports.show');
});
