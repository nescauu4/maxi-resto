<?php

use App\Http\Controllers\Erp\B2bController;
use App\Http\Controllers\Erp\CommandController;
use App\Http\Controllers\Erp\FinanceController;
use App\Http\Controllers\Erp\InvoiceController;
use App\Http\Controllers\Erp\ProductionController;
use App\Http\Controllers\Erp\PurchaseController;
use App\Http\Controllers\Erp\ReportController;
use App\Http\Controllers\Erp\StockController;
use Illuminate\Support\Facades\Route;

// Issued invoices are also open to the administrator, who has no other ERP permission.
Route::prefix('erp')->name('erp.')->middleware('can:invoices.read')->group(function () {
    Route::get('/faturas', [InvoiceController::class, 'index'])->name('invoices');
    Route::get('/faturas/{id}', [InvoiceController::class, 'show'])->whereNumber('id')->name('invoices.show');
    Route::post('/faturas/exportar', [InvoiceController::class, 'export'])->middleware('throttle:30,1')->name('invoices.export');
});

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
    Route::middleware('can:erp.recipes')->group(function () {
        Route::get('/receitas', [ProductionController::class, 'recipes'])->name('recipes');
        Route::get('/receitas/{product}', [ProductionController::class, 'recipe'])->whereNumber('product')->name('recipes.show');
    });
    Route::middleware('can:production.manage')->group(function () {
        Route::get('/producao', [ProductionController::class, 'orders'])->name('production');
        Route::get('/producao/{id}', [ProductionController::class, 'order'])->whereNumber('id')->name('production.show');
    });
    Route::middleware('can:erp.customers')->group(function () {
        Route::get('/clientes', [B2bController::class, 'customers'])->name('customers');
        Route::get('/clientes/{id}', [B2bController::class, 'customer'])->whereNumber('id')->name('customers.show');
    });
    Route::middleware('can:b2b.manage')->group(function () {
        Route::get('/b2b', [B2bController::class, 'index'])->name('b2b');
        Route::get('/b2b/cotacoes/{id}', [B2bController::class, 'quotation'])->whereNumber('id')->name('quotations.show');
        Route::get('/b2b/encomendas/{id}', [B2bController::class, 'order'])->whereNumber('id')->name('orders.show');
    });
    Route::middleware('can:erp.finance')->group(function () {
        Route::get('/financas', [FinanceController::class, 'summary'])->name('finance');
        Route::get('/contas-a-pagar', [FinanceController::class, 'payables'])->name('payables');
        Route::get('/contas-a-pagar/{id}', [FinanceController::class, 'obligation'])->whereNumber('id')->name('payables.show');
    });
    Route::get('/relatorios', [ReportController::class, 'index'])->middleware('can:reports.read')->name('reports');
    Route::post('/relatorios/exportar', [ReportController::class, 'export'])->middleware(['can:reports.export', 'throttle:30,1'])->name('reports.export');
    Route::get('/reconciliacao', [FinanceController::class, 'reconciliation'])->middleware('can:payments.reconcile')->name('reconciliation');
    Route::get('/fornecedores', [PurchaseController::class, 'suppliers'])->middleware('can:purchases.manage')->name('suppliers');
    Route::post('/operacoes/{operation}', CommandController::class)->middleware('throttle:60,1')->name('command');
});
