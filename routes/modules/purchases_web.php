<?php

use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    // Suppliers
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:purchases.view|suppliers.manage')
        ->name('suppliers.index');

    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:suppliers.manage')
        ->name('suppliers.store');

    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.manage')
        ->name('suppliers.update');

    Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.manage')
        ->name('suppliers.patch');

    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('permission:suppliers.manage')
        ->name('suppliers.destroy');

    // Purchases
    Route::get('/purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.view')
        ->name('purchases.index');

    Route::get('/purchases/create', [PurchaseController::class, 'create'])
        ->middleware('permission:purchases.create')
        ->name('purchases.create');

    Route::post('/purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.create')
        ->name('purchases.store');

    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])
        ->middleware('permission:purchases.view')
        ->name('purchases.show');

    Route::post('/purchases/{purchase}/receive', [PurchaseController::class, 'receive'])
        ->middleware('permission:purchases.receive')
        ->name('purchases.receive');

    Route::post('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])
        ->middleware('permission:purchases.create|purchases.receive')
        ->name('purchases.cancel');
});
