<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (TechNiPos)
|--------------------------------------------------------------------------
*/

Route::get('/health', function (): JsonResponse {
    return response()->json([
        'status' => 'ok',
        'service' => config('app.name', 'TechNiPos'),
        'timestamp' => now()->toIso8601String(),
    ]);
})->name('api.health');

require __DIR__.'/modules/auth_settings_api.php';
require __DIR__.'/modules/inventory_api.php';
require __DIR__.'/modules/purchases_api.php';
require __DIR__.'/modules/sales_api.php';
require __DIR__.'/modules/kardex_reports_api.php';
