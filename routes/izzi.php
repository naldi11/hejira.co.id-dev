<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Izzi\{OperationsController, MasterController, ReportController, SettingsController};

Route::middleware(['auth', 'check.branch', 'role:owner|super_admin|admin_izzi|kasir_izzi'])->prefix('izzi')->name('izzi.')->group(function () {
    Route::get('/', [OperationsController::class, 'dashboard'])->name('dashboard');
    Route::get('/stock', [OperationsController::class, 'stock'])->name('stock');
    Route::get('/stock/movements', [OperationsController::class, 'movements'])->name('movements');
    Route::get('/sales', [OperationsController::class, 'sales'])->name('sales');
    Route::get('/sales/{sale}', [OperationsController::class, 'show'])->whereNumber('sale')->name('sales.show');
    Route::get('/sales/{sale}/receipt', [OperationsController::class, 'show'])->whereNumber('sale')->name('sales.receipt');
    Route::get('/receipts', [OperationsController::class, 'receipts'])->name('receipts');
    Route::get('/shifts', [OperationsController::class, 'shifts'])->name('shifts');
    Route::get('/shifts/export', [OperationsController::class, 'shiftsExport'])->name('shifts.export');
    Route::get('/shifts/{shift}', [OperationsController::class, 'shiftShow'])->whereNumber('shift')->name('shifts.show');
    Route::get('/shifts/{shift}/print', [OperationsController::class, 'shiftPrint'])->whereNumber('shift')->name('shifts.print');
    Route::get('/reports/menu-sales', [ReportController::class, 'index'])->name('reports.menu-sales');
    Route::get('/reports/menu-sales/export', [ReportController::class, 'export'])->name('reports.menu-sales.export');
    Route::middleware('role:owner|admin_izzi|super_admin')->get('/settings', [SettingsController::class, 'edit'])->name('settings');
    Route::middleware('role:super_admin|admin_izzi|kasir_izzi')->prefix('warehouse-shipments')->name('warehouse-shipments.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Izzi\WarehouseShipmentController::class, 'index'])->name('index');
        Route::get('/{shipment}', [\App\Http\Controllers\Izzi\WarehouseShipmentController::class, 'show'])->whereNumber('shipment')->name('show');
        Route::get('/{shipment}/delivery-note', [\App\Http\Controllers\Izzi\WarehouseShipmentController::class, 'print'])->whereNumber('shipment')->name('print');
        Route::get('/{id}/receive', [\App\Http\Controllers\Master\ReceiptController::class, 'showReceiveForm'])->whereNumber('id')->name('receive-form');
        Route::post('/{id}/receive', [\App\Http\Controllers\Master\ReceiptController::class, 'receive'])->whereNumber('id')->name('receive');
        Route::get('/{id}/bast', [\App\Http\Controllers\Master\ReceiptController::class, 'print'])->whereNumber('id')->name('bast');
    });
    Route::middleware('role:kasir_izzi')->group(function () {
        Route::get('/pos', [OperationsController::class, 'pos'])->name('pos');
        Route::post('/pos', [OperationsController::class, 'checkout'])->name('checkout');
        Route::post('/shifts/open', [OperationsController::class, 'openShift'])->name('shifts.open');
        Route::post('/shifts/close', [OperationsController::class, 'closeShift'])->name('shifts.close');
    });
    Route::middleware('role:admin_izzi|super_admin')->group(function () {
        Route::get('/ingredients', [MasterController::class, 'ingredients'])->name('ingredients');
        Route::post('/ingredients', [MasterController::class, 'saveIngredient'])->name('ingredients.store');
        Route::put('/ingredients/{product}', [MasterController::class, 'saveIngredient'])->whereNumber('product')->name('ingredients.update');
        Route::get('/menus', [MasterController::class, 'menus'])->name('menus');
        Route::get('/menus/create', [MasterController::class, 'menuForm'])->name('menus.create');
        Route::post('/menus', [MasterController::class, 'saveMenu'])->name('menus.store');
        Route::get('/menus/{menu}/edit', [MasterController::class, 'menuForm'])->whereNumber('menu')->name('menus.edit');
        Route::put('/menus/{menu}', [MasterController::class, 'saveMenu'])->whereNumber('menu')->name('menus.update');
        Route::get('/receipts/create', [OperationsController::class, 'receiveForm'])->name('receipts.create');
        Route::post('/receipts', [OperationsController::class, 'receive'])->name('receipts.store');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/sales/{sale}/cancel', [OperationsController::class, 'cancel'])->whereNumber('sale')->name('sales.cancel');
    });
});
