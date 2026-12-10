<?php

use App\Http\Controllers\CashSessionController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    // POS terminal workspace & live product catalog
    Route::get('/pos', [PosController::class, 'index'])
        ->middleware('permission:sales.create')
        ->name('pos.index');

    Route::get('/pos/products', [PosController::class, 'products'])
        ->middleware('permission:sales.create')
        ->name('pos.products');

    // Sales history, creation, detail, void & return
    Route::get('/sales', [SaleController::class, 'index'])
        ->middleware('permission:sales.view')
        ->name('sales.index');

    Route::post('/sales', [SaleController::class, 'store'])
        ->middleware('permission:sales.create')
        ->name('sales.store');

    Route::get('/sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view')
        ->name('sales.show');

    Route::post('/sales/{sale}/void', [SaleController::class, 'void'])
        ->middleware('permission:sales.void')
        ->name('sales.void');

    Route::post('/sales/{sale}/return', [SaleController::class, 'returnItems'])
        ->middleware('permission:sales.return')
        ->name('sales.return');

    // Cash register sessions & manual movements
    Route::prefix('cash-sessions')->name('cash-sessions.')->middleware('permission:cash.manage')->group(function (): void {
        Route::get('/current', [CashSessionController::class, 'current'])->name('current');
        Route::post('/open', [CashSessionController::class, 'open'])->name('open');
        Route::post('/{cashSession}/movements', [CashSessionController::class, 'movement'])->name('movements.store');
        Route::post('/{cashSession}/close', [CashSessionController::class, 'close'])->name('close');
    });
});
