<?php

use App\Http\Controllers\Mvl\CustomerController;
use Illuminate\Support\Facades\Route;

// MVL-B: customer at the table through the QR, without a login. Each phone sees only its own orders (PR-19).
Route::get('/m/{token}', [CustomerController::class, 'scan'])->middleware('throttle:mesa-qr')->where('token', '[A-Za-z0-9]{32,80}')->name('cliente.scan');
Route::prefix('mesa')->name('cliente.')->middleware(['throttle:mesa', 'cache.headers:no_store;private'])->group(function () {
    Route::get('/', [CustomerController::class, 'index'])->name('index');
    Route::get('/estado', [CustomerController::class, 'live'])->name('live');
    Route::post('/rever', [CustomerController::class, 'review'])->name('review');
    Route::post('/pedidos', [CustomerController::class, 'store'])->name('store');
    Route::post('/chamadas/{kind}', [CustomerController::class, 'call'])->where('kind', 'garcom|conta')->name('call');
    Route::post('/chamadas/{id}/cancelar', [CustomerController::class, 'cancelCall'])->whereNumber('id')->name('call.cancel');
    Route::post('/pedidos/{id}/{answer}', [CustomerController::class, 'answer'])->whereNumber('id')->where('answer', 'aceitar|retirar')->name('answer');
});
