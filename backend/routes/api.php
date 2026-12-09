<?php

declare(strict_types=1);

use App\Modules\Cart\Http\CartController;
use App\Modules\Catalog\Http\CatalogController;
use App\Modules\Checkout\Http\CheckoutController;
use App\Modules\Customer\Http\CustomerController;
use App\Shared\Http\Middleware\JwtAuthMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

// Health probes
Route::get('/health/live', fn () => response()->json(['status' => 'ok']));
Route::get('/health/ready', function () {
    $checks = [];
    $ok = true;
    foreach (['mysql', 'pgsql'] as $conn) {
        try {
            DB::connection($conn)->select('SELECT 1');
            $checks[$conn] = 'up';
        } catch (Throwable $e) {
            $checks[$conn] = 'down: '.$e->getMessage();
            $ok = false;
        }
    }
    try {
        Redis::ping();
        $checks['redis'] = 'up';
    } catch (Throwable $e) {
        $checks['redis'] = 'down: '.$e->getMessage();
        $ok = false;
    }

    return response()->json(['status' => $ok ? 'ready' : 'degraded', 'checks' => $checks], $ok ? 200 : 503);
});

Route::prefix('api/v1')->group(function (): void {
    // Auth
    Route::post('/auth/register', [CustomerController::class, 'register']);
    Route::post('/auth/login', [CustomerController::class, 'login']);
    Route::post('/auth/refresh', [CustomerController::class, 'refresh']);

    // Catalog & Search
    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/products', [CatalogController::class, 'products']);
    Route::get('/products/{slug}', [CatalogController::class, 'show']);
    Route::get('/search', [CatalogController::class, 'search']);

    // Cart (Guest or Authenticated)
    Route::middleware(JwtAuthMiddleware::class.':optional')->group(function (): void {
        Route::get('/cart', [CartController::class, 'show']);
        Route::post('/cart/items', [CartController::class, 'addItem']);
        Route::patch('/cart/items/{id}', [CartController::class, 'updateItem']);
        Route::delete('/cart/items/{id}', [CartController::class, 'removeItem']);
    });

    // Authenticated Customer Routes
    Route::middleware(JwtAuthMiddleware::class.':required')->group(function (): void {
        Route::post('/auth/logout', [CustomerController::class, 'logout']);
        Route::get('/me', [CustomerController::class, 'me']);
        Route::put('/me', [CustomerController::class, 'updateMe']);
        Route::get('/me/addresses', [CustomerController::class, 'listAddresses']);
        Route::post('/me/addresses', [CustomerController::class, 'createAddress']);
        Route::put('/me/addresses/{id}', [CustomerController::class, 'updateAddress']);
        Route::delete('/me/addresses/{id}', [CustomerController::class, 'deleteAddress']);
        Route::post('/cart/merge', [CartController::class, 'merge']);

        Route::post('/checkout', [CheckoutController::class, 'store']);
        Route::get('/orders', [CheckoutController::class, 'listOrders']);
        Route::get('/orders/{orderNumber}', [CheckoutController::class, 'showOrder']);
        Route::post('/orders/{orderNumber}/cancel', [CheckoutController::class, 'cancelOrder']);
    });

    // Admin Routes
    Route::middleware(JwtAuthMiddleware::class.':admin')->prefix('admin')->group(function (): void {
        Route::post('/products', [CatalogController::class, 'store']);
        Route::put('/products/{id}', [CatalogController::class, 'update']);
        Route::delete('/products/{id}', [CatalogController::class, 'destroy']);
        Route::post('/media/upload', [CatalogController::class, 'uploadMedia']);
    });

    // Payment Webhooks (HMAC verified)
    Route::post('/webhooks/stripe', [CheckoutController::class, 'stripeWebhook']);
    Route::post('/webhooks/adyen', [CheckoutController::class, 'adyenWebhook']);
});
