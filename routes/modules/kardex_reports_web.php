<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KardexController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view|dashboard.view_limited')
        ->name('dashboard');

    Route::get('/kardex', [KardexController::class, 'index'])
        ->middleware('permission:kardex.view')
        ->name('kardex.index');

    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')
        ->name('reports.index');

    Route::get('/reports/export/{type}/{format}', [ReportController::class, 'export'])
        ->middleware('permission:reports.export')
        ->whereIn('format', ['pdf', 'excel', 'csv'])
        ->name('reports.export');
});
