<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TransitionController;

Route::middleware(['auth', 'verified'])
    ->prefix('transitions')
    ->name('transitions.')
    ->group(function () {

        Route::get('/', [TransitionController::class, 'index'])->name('index');
        Route::get('/create', [TransitionController::class, 'create'])->name('create');
        Route::post('/', [TransitionController::class, 'store'])->name('store');

        // Bulk actions
        Route::delete('/bulk-destroy', [TransitionController::class, 'bulkDestroy'])->name('bulk-destroy');

        // Resource items
        Route::get('/{id}/edit', [TransitionController::class, 'edit'])->name('edit');
        Route::put('/{id}', [TransitionController::class, 'update'])->name('update');
        Route::delete('/{id}', [TransitionController::class, 'destroy'])->name('destroy');
    });