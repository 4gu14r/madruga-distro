<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SupplierController;

Route::middleware(['auth', 'verified'])
    ->prefix('suppliers')
    ->name('suppliers.')
    ->group(function () {

        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::get('/create', [SupplierController::class, 'create'])->name('create');
        Route::post('/', [SupplierController::class, 'store'])->name('store');

        // Bulk actions
        Route::delete('/bulk-destroy', [SupplierController::class, 'bulkDestroy'])->name('bulk-destroy');

        // Resource items
        Route::get('/{id}/edit', [SupplierController::class, 'edit'])->name('edit');
        Route::put('/{id}', [SupplierController::class, 'update'])->name('update');
        Route::delete('/{id}', [SupplierController::class, 'destroy'])->name('destroy');
    });