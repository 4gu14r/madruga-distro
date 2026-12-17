<?php

use App\Http\Controllers\Api\LookupController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Lookup routes
|--------------------------------------------------------------------------
|
| One generic set of routes serves every "lookup" module (auxiliary/foreign
| tables such as Category, Brand, Status...) registered in config/lookups.php.
| Consumed by the <SelectCreatable> component to search, create and delete
| options inline, without leaving the parent module's form.
|
*/

Route::middleware(['auth', 'verified'])
    ->prefix('lookups')
    ->name('lookups.')
    ->group(function () {
        Route::get('/{key}', [LookupController::class, 'index'])->name('index');
        Route::post('/{key}', [LookupController::class, 'store'])->name('store');
        Route::delete('/{key}/{id}', [LookupController::class, 'destroy'])->name('destroy');
    });
