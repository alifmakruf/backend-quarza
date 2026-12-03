<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\UserController;
use App\Services\InventoryService;
use Illuminate\Support\Facades\Route;

Route::get('/', function (InventoryService $inventory) {
    return response()->json([
        'ok' => true,
        'service' => 'QUARZA POS & Sales API',
        'inventory_driver' => $inventory->driver(),
        'endpoints' => [
            'GET /api/health',
            'POST /api/auth/login',
            'POST /api/auth/demo-login',
            'GET /api/products',
            'POST /api/products',
            'PUT /api/products/{identifier}',
            'GET /api/orders',
            'POST /api/orders',
            'GET /api/transactions',
            'GET /api/customers',
            'GET /api/users (admin)',
        ],
    ]);
});

Route::get('/health', function (InventoryService $inventory) {
    return response()->json([
        'ok' => true,
        'service' => 'backend-quarza',
        'inventory_driver' => $inventory->driver(),
        'timestamp' => now()->toIso8601String(),
    ]);
});

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/demo-login', [AuthController::class, 'demoLogin']);
});

Route::middleware('auth.token')->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/store-info', function (InventoryService $inventory) {
        return response()->json([
            'store' => config('pos.store'),
            'config' => [
                'ppn_rate' => config('pos.ppn_rate'),
                'vip_threshold' => config('pos.vip_threshold'),
                'low_stock_threshold' => config('pos.low_stock_threshold'),
                'inventory_driver' => $inventory->driver(),
            ],
        ]);
    });

    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{identifier}', [ProductController::class, 'show']);
    Route::put('/products/{identifier}', [ProductController::class, 'update']);
    Route::patch('/products/{identifier}/stock', [ProductController::class, 'adjustStock']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{identifier}', [OrderController::class, 'show']);
    Route::put('/orders/{identifier}', [OrderController::class, 'update']);
    Route::post('/orders/{identifier}/merge', [OrderController::class, 'merge']);
    Route::post('/orders/{identifier}/pay', [OrderController::class, 'pay']);
    Route::post('/orders/{identifier}/cancel', [OrderController::class, 'cancel']);

    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::get('/customers', [CustomerController::class, 'index']);

    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{id}', [UserController::class, 'update']);
    Route::delete('/users/{id}', [UserController::class, 'destroy']);
});
