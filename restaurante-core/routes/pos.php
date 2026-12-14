<?php

use App\Http\Controllers\Pos\CatalogController;
use App\Http\Controllers\Pos\CounterController;
use App\Http\Controllers\Pos\TableController;
use Illuminate\Support\Facades\Route;

Route::prefix('pos')->name('pos.')->group(function () {
    Route::middleware('can:catalog.read')->group(function () {
        Route::get('/catalogo', [CatalogController::class, 'index'])->name('catalog');
        Route::get('/catalogo/{id}', [CatalogController::class, 'edit'])->whereNumber('id')->name('catalog.edit');
        Route::post('/catalogo/{operation}', [CatalogController::class, 'save'])->middleware('throttle:30,1')->name('catalog.save');
    });
    Route::middleware('can:cash.read')->group(function () {
        Route::get('/', [CounterController::class, 'index'])->name('index');
        Route::post('/terminal', [CounterController::class, 'bind'])->middleware('throttle:10,1')->name('bind');
        Route::delete('/terminal', [CounterController::class, 'unbind'])->name('unbind');
        Route::get('/caixa', [CounterController::class, 'cash'])->name('cash');
        Route::get('/fechos/{id}', [CounterController::class, 'closure'])->whereNumber('id')->name('closures.show');
        Route::get('/pedidos/{id}', [CounterController::class, 'order'])->whereNumber('id')->name('orders.show');
        Route::get('/vendas/{id}', [CounterController::class, 'sale'])->whereNumber('id')->name('sales.show');
        Route::get('/pendentes', [CounterController::class, 'pending'])->name('pending');
        Route::get('/mesas', [TableController::class, 'index'])->name('tables');
        Route::get('/mesas/atendimentos/{id}', [TableController::class, 'show'])->whereNumber('id')->name('tables.show');
        Route::post('/operacoes/{operation}', [CounterController::class, 'command'])->middleware('throttle:90,1')->name('command');
    });
});
