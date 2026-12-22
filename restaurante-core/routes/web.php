<?php

use App\Http\Controllers\Adm\AuditController;
use App\Http\Controllers\Adm\DashboardController;
use App\Http\Controllers\Adm\IdentityController;
use App\Http\Controllers\Adm\InstallationController;
use App\Http\Controllers\Adm\InvoicingController;
use App\Http\Controllers\Adm\PrinterController;
use App\Http\Controllers\Adm\QrController;
use App\Http\Controllers\Adm\SignageController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});
require __DIR__.'/cliente.php';
require __DIR__.'/tv.php';
// MVL-D: public PWA files (no page or data in them).
Route::get('/sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');
Route::get('/equipa.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/device/{kind}/identity', [InstallationController::class, 'deviceIdentity'])->middleware('throttle:30,1')->where('kind', 'POS|KDS|TV|PRINT');
Route::middleware(['auth', 'active.session'])->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    require __DIR__.'/pos.php';
    require __DIR__.'/erp.php';
    require __DIR__.'/mvl.php';
    Route::get('/palavra-passe', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/palavra-passe', [AuthController::class, 'updatePassword'])->name('password.update');
    Route::prefix('adm')->name('adm.')->group(function () {
        Route::get('/', DashboardController::class)->middleware('can:adm.access')->name('index');
        Route::middleware('can:identity.users.manage')->group(function () {
            Route::get('/users', [IdentityController::class, 'index'])->name('users.index');
            Route::get('/users/create', [IdentityController::class, 'create'])->name('users.create');
            Route::post('/users', [IdentityController::class, 'store'])->name('users.store');
            Route::get('/users/{user}', [IdentityController::class, 'show'])->name('users.show');
            Route::put('/users/{user}', [IdentityController::class, 'update'])->name('users.update');
            Route::put('/users/{user}/active', [IdentityController::class, 'active'])->name('users.active');
            Route::post('/users/{user}/recovery', [IdentityController::class, 'recover'])->name('users.recover');
        });
        Route::put('/users/{user}/permissions', [IdentityController::class, 'permissions'])->middleware('can:identity.permissions.manage')->name('users.permissions');
        Route::middleware('can:devices.manage')->group(function () {
            Route::get('/impressoras', [PrinterController::class, 'index'])->name('printers.index');
            Route::post('/impressoras/{id}/configurar', [PrinterController::class, 'configure'])->whereNumber('id')->name('printers.configure');
            Route::post('/impressoras/terminais/{id}', [PrinterController::class, 'assign'])->whereNumber('id')->name('printers.assign');
            Route::post('/impressoras/{id}/gaveta', [PrinterController::class, 'drawer'])->whereNumber('id')->middleware('throttle:20,1')->name('printers.drawer');
            Route::post('/impressoras/{id}/teste', [PrinterController::class, 'test'])->whereNumber('id')->middleware('throttle:20,1')->name('printers.test');
        });
        Route::prefix('tvs')->name('tvs.')->middleware('can:signage.manage')->group(function () {
            Route::get('/', [SignageController::class, 'index'])->name('index');
            Route::get('/conteudos', [SignageController::class, 'media'])->name('media');
            Route::post('/conteudos', [SignageController::class, 'upload'])->middleware('throttle:30,1')->name('media.upload');
            Route::get('/conteudos/{id}', [SignageController::class, 'file'])->whereNumber('id')->name('media.file');
            Route::put('/conteudos/{id}/estado', [SignageController::class, 'mediaState'])->whereNumber('id')->name('media.state');
            Route::post('/playlists', [SignageController::class, 'createPlaylist'])->name('playlists.store');
            Route::get('/playlists/{id}', [SignageController::class, 'playlist'])->whereNumber('id')->name('playlists.show');
            Route::post('/playlists/{id}/itens', [SignageController::class, 'addItem'])->whereNumber('id')->name('items.store');
            Route::put('/playlists/{id}/itens/{item}', [SignageController::class, 'updateItem'])->whereNumber(['id', 'item'])->name('items.update');
            Route::post('/playlists/{id}/itens/{item}/mover/{direction}', [SignageController::class, 'moveItem'])->whereNumber(['id', 'item'])->whereIn('direction', ['up', 'down'])->name('items.move');
            Route::delete('/playlists/{id}/itens/{item}', [SignageController::class, 'removeItem'])->whereNumber(['id', 'item'])->name('items.destroy');
            Route::put('/{device}/playlist', [SignageController::class, 'configure'])->whereNumber('device')->name('configure');
            Route::post('/{device}/horarios', [SignageController::class, 'addSlot'])->whereNumber('device')->name('slots.store');
            Route::delete('/{device}/horarios/{slot}', [SignageController::class, 'removeSlot'])->whereNumber(['device', 'slot'])->name('slots.destroy');
            Route::post('/{device}/publicar', [SignageController::class, 'publish'])->whereNumber('device')->name('publish');
            Route::get('/{device}/previsao', [SignageController::class, 'preview'])->whereNumber('device')->name('preview');
            Route::get('/{device}/previsao/manifesto', [SignageController::class, 'previewManifest'])->whereNumber('device')->name('preview.manifest');
        });
        Route::get('/installation/{kind}', [InstallationController::class, 'index'])->name('installation.index');
        Route::get('/installation/{kind}/create', [InstallationController::class, 'form'])->name('installation.create');
        Route::get('/installation/{kind}/{id}/edit', [InstallationController::class, 'form'])->whereNumber('id')->name('installation.edit');
        Route::post('/installation/{kind}', [InstallationController::class, 'save'])->name('installation.store');
        Route::put('/installation/{kind}/{id}', [InstallationController::class, 'save'])->whereNumber('id')->name('installation.update');
        Route::post('/devices/{id}/credential/{operation}', [InstallationController::class, 'credential'])->middleware('can:devices.manage')->whereNumber('id')->where('operation', 'issue|revoke')->name('devices.credential');
        Route::prefix('faturacao')->name('invoicing')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [InvoicingController::class, 'index']);
            Route::put('/', [InvoicingController::class, 'update'])->name('.update');
            Route::post('/taxas', [InvoicingController::class, 'storeRate'])->name('.rates.store');
            Route::post('/taxas/{id}/estado', [InvoicingController::class, 'toggleRate'])->whereNumber('id')->name('.rates.toggle');
        });
        Route::middleware('can:settings.manage')->group(function () {
            Route::get('/qr', [QrController::class, 'index'])->name('qr.index');
            Route::get('/qr/imprimir', [QrController::class, 'print'])->name('qr.print');
            Route::post('/qr/{id}/{operation}', [QrController::class, 'change'])->whereNumber('id')->where('operation', 'emitir|revogar')->middleware('throttle:30,1')->name('qr.change');
        });
        Route::get('/settings', [InstallationController::class, 'settings'])->middleware('can:settings.manage')->name('settings');
        Route::put('/settings', [InstallationController::class, 'updateSettings'])->middleware('can:settings.manage')->name('settings.update');
        Route::get('/diagnosis', [DashboardController::class, 'diagnosis'])->middleware('can:settings.manage')->name('diagnosis');
        Route::middleware('can:audit.read')->group(function () {
            Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
            Route::post('/audit/export', [AuditController::class, 'export'])->middleware('can:audit.export')->name('audit.export');
            Route::get('/audit/{id}', [AuditController::class, 'show'])->whereNumber('id')->name('audit.show');
        });
    });
});
