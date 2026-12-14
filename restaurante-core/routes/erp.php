<?php

use App\Http\Controllers\Erp\CommandController;
use App\Http\Controllers\Erp\PurchaseController;
use App\Http\Controllers\Erp\StockController;
use Illuminate\Support\Facades\Route;

Route::prefix('erp')->name('erp.')->middleware('can:erp.access')->group(function () {
    Route::get('/', [StockController::class, 'home'])->name('index');
    Route::middleware('can:stock.read')->group(function () {
        Route::get('/stock', [StockController::class, 'stock'])->name('stock');
        Route::get('/movimentos', [StockController::class, 'movements'])->name('movements');
        Route::get('/contagens', [StockController::class, 'counts'])->name('counts');
        Route::get('/contagens/{id}', [StockController::class, 'count'])->whereNumber('id')->name('counts.show');
    });
    Route::middleware('can:erp.purchases')->group(function () {
        Route::get('/compras', [PurchaseController::class, 'index'])->name('purchases');
        Route::get('/compras/nova', [PurchaseController::class, 'create'])->middleware('can:purchases.manage')->name('purchases.create');
        Route::get('/compras/{id}', [PurchaseController::class, 'show'])->whereNumber('id')->name('purchases.show');
    });
    Route::get('/fornecedores', [PurchaseController::class, 'suppliers'])->middleware('can:purchases.manage')->name('suppliers');
    Route::post('/operacoes/{operation}', CommandController::class)->middleware('throttle:60,1')->name('command');
});
