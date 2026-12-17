<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\StockController;

Route::middleware(['auth', 'verified'])
    ->prefix('stocks')
    ->name('stocks.')
    ->group(function () {

        Route::get('/', [StockController::class, 'index'])->name('index');
        Route::get('/create', [StockController::class, 'create'])->name('create');
        Route::post('/', [StockController::class, 'store'])->name('store');

        // Bulk actions
        Route::delete('/bulk-destroy', [StockController::class, 'bulkDestroy'])->name('bulk-destroy');

        // Resource items
        Route::get('/{id}/edit', [StockController::class, 'edit'])->name('edit');
        Route::put('/{id}', [StockController::class, 'update'])->name('update');
        Route::delete('/{id}', [StockController::class, 'destroy'])->name('destroy');
    });