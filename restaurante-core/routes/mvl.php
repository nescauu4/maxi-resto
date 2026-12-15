<?php

use App\Http\Controllers\Mvl\DiagnosticsController;
use App\Http\Controllers\Mvl\StaffController;
use Illuminate\Support\Facades\Route;

// MVL-A/MVL-B: staff on a phone, with individual login and the core permissions; no payment operations exist here.
Route::prefix('mvl')->name('mvl.')->middleware(['can:orders.create', 'cache.headers:no_store;private'])->group(function () {
    Route::get('/', [StaffController::class, 'index'])->name('index');
    Route::get('/pedidos-qr', [StaffController::class, 'qr'])->name('qr.live');
    Route::get('/mesas/{id}', [StaffController::class, 'show'])->whereNumber('id')->name('tables.show');
    Route::get('/mesas/{id}/estado', [StaffController::class, 'live'])->whereNumber('id')->name('tables.live');
    Route::get('/diagnostico', [DiagnosticsController::class, 'show'])->name('diagnostics');
    Route::get('/diagnostico/ping', [DiagnosticsController::class, 'ping'])->name('diagnostics.ping');
    Route::post('/operacoes/{operation}', [StaffController::class, 'command'])->middleware('throttle:90,1')->name('command');
});
