<?php

use App\Http\Controllers\Api\SmartAppCatalogController;
use App\Http\Controllers\Api\SmartAppSalesController;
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

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'abilities:sales:write'])
    ->name('api.v1.sales.')
    ->group(function (): void {
        Route::post('/sales/orders', [SmartAppSalesController::class, 'store'])
            ->name('orders.store');
    });
