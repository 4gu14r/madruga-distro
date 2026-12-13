<?php

use App\Http\Controllers\Api\SmartAppCatalogController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'abilities:catalog:read'])
    ->name('api.v1.')
    ->group(function (): void {
        Route::get('/catalog/categories', [SmartAppCatalogController::class, 'categories'])
            ->name('catalog.categories');

        Route::get('/catalog/products', [SmartAppCatalogController::class, 'products'])
            ->name('catalog.products');
    });
