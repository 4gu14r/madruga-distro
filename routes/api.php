<?php

use App\Http\Controllers\Api\SmartAppCatalogController;
use App\Http\Controllers\Api\SmartAppSalesController;
use App\Http\Controllers\Api\TelegramWebhookController;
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

// Telegram validates this public endpoint with X-Telegram-Bot-Api-Secret-Token.
Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->middleware('throttle:30,1')
    ->name('api.telegram.webhook');
