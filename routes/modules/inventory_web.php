<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    // Products & Catalog
    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products.index');

    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('products.show');

    Route::post('/products', [ProductController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('products.store');

    Route::match(['put', 'patch'], '/products/{product}', [ProductController::class, 'update'])
        ->middleware('permission:products.edit')
        ->name('products.update');

    Route::patch('/products/{product}/toggle', [ProductController::class, 'toggleStatus'])
        ->middleware('permission:products.edit')
        ->name('products.toggle');

    Route::delete('/products/{product}', [ProductController::class, 'destroy'])
        ->middleware('permission:products.edit')
        ->name('products.destroy');

    // Categories & Subcategories
    Route::get('/categories', [CategoryController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('categories.index');

    Route::post('/categories', [CategoryController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('categories.store');

    Route::match(['put', 'patch'], '/categories/{category}', [CategoryController::class, 'update'])
        ->middleware('permission:products.edit')
        ->name('categories.update');

    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('permission:products.edit')
        ->name('categories.destroy');

    // Measurement Units
    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('units.index');

    Route::post('/units', [UnitController::class, 'store'])
        ->middleware('permission:products.create')
        ->name('units.store');

    Route::match(['put', 'patch'], '/units/{unit}', [UnitController::class, 'update'])
        ->middleware('permission:products.edit')
        ->name('units.update');

    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])
        ->middleware('permission:products.edit')
        ->name('units.destroy');

    // Inventory & Adjustments
    Route::get('/inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view|products.view')
        ->name('inventory.index');

    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])
        ->middleware('permission:inventory.adjust')
        ->name('inventory.adjust');
});
