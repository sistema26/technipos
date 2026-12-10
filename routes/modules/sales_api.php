<?php

use App\Http\Controllers\CashSessionController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->group(function (): void {
    // POS catalog endpoint
    Route::get('/pos/products', [PosController::class, 'products'])
        ->middleware('permission:sales.create')
        ->name('api.pos.products');

    // Sales API
    Route::get('/sales', [SaleController::class, 'index'])
        ->middleware('permission:sales.view')
        ->name('api.sales.index');

    Route::post('/sales', [SaleController::class, 'store'])
        ->middleware('permission:sales.create')
        ->name('api.sales.store');

    Route::get('/sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view')
        ->name('api.sales.show');

    Route::post('/sales/{sale}/void', [SaleController::class, 'void'])
        ->middleware('permission:sales.void')
        ->name('api.sales.void');

    Route::post('/sales/{sale}/return', [SaleController::class, 'returnItems'])
        ->middleware('permission:sales.return')
        ->name('api.sales.return');

    // Cash sessions API
    Route::prefix('cash-sessions')->name('api.cash-sessions.')->middleware('permission:cash.manage')->group(function (): void {
        Route::get('/current', [CashSessionController::class, 'current'])->name('current');
        Route::post('/open', [CashSessionController::class, 'open'])->name('open');
        Route::post('/{cashSession}/movements', [CashSessionController::class, 'movement'])->name('movements.store');
        Route::post('/{cashSession}/close', [CashSessionController::class, 'close'])->name('close');
    });
});
