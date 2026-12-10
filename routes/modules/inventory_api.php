<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->group(function (): void {
    // Products API
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('api.products.index');

    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('api.products.show');

    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('api.products.store');

    Route::match(['put', 'patch'], '/products/{product}', [ProductController::class, 'update'])
        ->middleware('permission:products.edit')
        ->name('api.products.update');

    Route::patch('/products/{product}/toggle', [ProductController::class, 'toggleStatus'])
        ->middleware('permission:products.edit')
        ->name('api.products.toggle');

    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.edit')
        ->name('api.products.destroy');

    // Categories API
    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('api.categories.index');

    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('api.categories.store');

    Route::match(['put', 'patch'], '/categories/{category}', [CategoryController::class, 'update'])
        ->middleware('permission:products.edit')
        ->name('api.categories.update');

    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('permission:products.edit')
        ->name('api.categories.destroy');

    // Units API
    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('api.units.index');

    Route::post('/units', [UnitController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('api.units.store');

    Route::match(['put', 'patch'], '/units/{unit}', [UnitController::class, 'update'])
        ->middleware('permission:products.edit')
        ->name('api.units.update');

    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])
        ->middleware('permission:products.edit')
        ->name('api.units.destroy');

    // Inventory API
    Route::get('/inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view|products.view')
        ->name('api.inventory.index');

    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])
        ->middleware('permission:inventory.adjust')
        ->name('api.inventory.adjust');
});
