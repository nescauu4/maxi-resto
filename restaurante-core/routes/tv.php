<?php

use App\Http\Controllers\Tv\PlayerController;
use Illuminate\Support\Facades\Route;

// DEV-B: TV players authenticate with their own device credential (a cookie set at activation), never a user account.
Route::prefix('tv')->name('tv.')->group(function () {
    Route::get('/', [PlayerController::class, 'start'])->name('start');
    Route::post('/', [PlayerController::class, 'activate'])->middleware('throttle:10,1')->name('activate');
    Route::get('/leitor', [PlayerController::class, 'player'])->name('player');
    Route::get('/sw.js', [PlayerController::class, 'serviceWorker'])->name('sw');
    Route::get('/manifesto', [PlayerController::class, 'manifest'])->middleware('throttle:20,1')->name('manifest');
    Route::get('/media/{checksum}', [PlayerController::class, 'media'])->where('checksum', '[a-f0-9]{64}')->middleware('throttle:240,1')->name('media');
});
