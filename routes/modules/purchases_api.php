<?php

use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->group(function (): void {
    // Suppliers API
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:purchases.view|suppliers.manage')
        ->name('api.suppliers.index');

    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:suppliers.manage')
        ->name('api.suppliers.store');

    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])
        ->middleware('permission:purchases.view|suppliers.manage')
        ->name('api.suppliers.show');

    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.manage')
        ->name('api.suppliers.update');

    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('permission:suppliers.manage')
        ->name('api.suppliers.destroy');

    // Purchases API
    Route::get('/purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.view')
        ->name('api.purchases.index');

    Route::post('/purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.create')
        ->name('api.purchases.store');

    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])
        ->middleware('permission:purchases.view')
        ->name('api.purchases.show');

    Route::post('/purchases/{purchase}/receive', [PurchaseController::class, 'receive'])
        ->middleware('permission:purchases.receive')
        ->name('api.purchases.receive');

    Route::post('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])
        ->middleware('permission:purchases.create|purchases.receive')
        ->name('api.purchases.cancel');
});
