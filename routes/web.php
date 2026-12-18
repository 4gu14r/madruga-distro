<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TelegramConnectionController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\UserController; 
use App\Http\Controllers\Admin\AuditLogController;
use App\Services\Dashboard\DashboardService;
use Illuminate\Support\Facades\Http; 

Route::get('/', function () {
        return redirect('/dashboard');
});

Route::get('/dashboard', function (DashboardService $dashboardService) {
    $dashboardData = $dashboardService->build();

    return Inertia::render('Dashboard', [
        'widgets' => $dashboardData 
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::prefix('profile/telegram')->name('profile.telegram.')->middleware('verified')->group(function (): void {
        Route::post('/link', [TelegramConnectionController::class, 'start'])->name('link');
        Route::post('/confirm/{linkToken}', [TelegramConnectionController::class, 'confirm'])->name('confirm');
        Route::delete('/', [TelegramConnectionController::class, 'disconnect'])->name('disconnect');
    });

    Route::prefix('admin')->name('admin.')->middleware('verified')->group(function () {
        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::post('/permissions/sync', [PermissionController::class, 'sync'])->name('permissions.sync');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');

        Route::resource('audit-logs', AuditLogController::class)->only(['index', 'show']);
    });
});

require __DIR__.'/auth.php';
require __DIR__.'/lookups.php';

foreach (glob(__DIR__ . '/modules/*.php') as $file) {
    Route::middleware('web')->group($file);
}

if (str_contains(request()->getHost(), 'ngrok-free.dev')) {
    
    $vitePrefixes = [
        '@vite', 
        'resources', 
        'node_modules', 
        'lang', 
        'vendor', 
        '@id'
    ];

    foreach ($vitePrefixes as $prefix) {
        Route::get("/{$prefix}/{any}", function ($any) use ($prefix) {
            $url = 'http://host.docker.internal:5173/' . $prefix . '/' . $any;
            
            if (!empty(request()->getQueryString())) {
                $url .= '?' . request()->getQueryString();
            }

            $response = Http::get($url);
            
            return response($response->body(), $response->status())
                ->header('Content-Type', 'application/javascript');
        })->where('any', '.*');
    }

    Route::get('/@vite/client', function () {
        $response = Http::get('http://host.docker.internal:5173/@vite/client');
        return response($response->body(), 200)
            ->header('Content-Type', 'application/javascript');
    });
}