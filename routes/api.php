<?php

use App\Http\Controllers\Api\CourierWebhookController;
use App\Http\Controllers\Api\StorefrontAuthController;
use App\Http\Controllers\Api\StorefrontController;
use App\Http\Controllers\Api\StorefrontMarketingController;
use App\Http\Controllers\Api\StorefrontOrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/v1/webhooks/courier/{provider}', [CourierWebhookController::class, 'handle'])->middleware('throttle:120,1');

Route::prefix('v1/store')->group(function () {
    // Public storefront settings & pages
    Route::get('/settings', [StorefrontController::class, 'settings']);
    Route::get('/pages/{slug}', [StorefrontController::class, 'pageShow']);

    // Public catalog
    Route::get('/products', [StorefrontController::class, 'products']);
    Route::get('/products/{slug}', [StorefrontController::class, 'productShow']);
    Route::get('/products/{slug}/related', [StorefrontController::class, 'productRelated']);
    Route::get('/products/{slug}/reviews', [StorefrontController::class, 'productReviews']);
    Route::post('/products/{slug}/reviews', [StorefrontController::class, 'storeReview'])->middleware('throttle:30,1');
    Route::get('/categories', [StorefrontController::class, 'categories']);
    Route::get('/brands', [StorefrontController::class, 'brands']);

    // Marketing
    Route::get('/banners', [StorefrontMarketingController::class, 'banners']);
    Route::get('/flash-sales', [StorefrontMarketingController::class, 'flashSales']);
    Route::post('/coupons/validate', [StorefrontMarketingController::class, 'validateCoupon'])->middleware('throttle:30,1');
    Route::post('/newsletter', [StorefrontMarketingController::class, 'subscribeNewsletter'])->middleware('throttle:30,1');
    Route::post('/contact', [StorefrontMarketingController::class, 'submitContact'])->middleware('throttle:30,1');

    // Checkout & order tracking
    Route::post('/checkout-draft', [StorefrontOrderController::class, 'saveDraft'])->middleware('throttle:30,1');
    Route::post('/orders', [StorefrontOrderController::class, 'store'])->middleware('throttle:30,1');
    Route::get('/orders/track/{trackingCode}', [StorefrontOrderController::class, 'track'])->middleware('throttle:30,1');
    Route::post('/orders/track', [StorefrontOrderController::class, 'trackLookup'])->middleware('throttle:30,1');
    Route::post('/orders/{orderNumber}/return', [StorefrontOrderController::class, 'requestReturn'])->middleware('throttle:15,1');

    // SSLCommerz callbacks
    Route::post('/sslcommerz/success', [StorefrontOrderController::class, 'sslcommerzSuccess']);
    Route::post('/sslcommerz/fail', [StorefrontOrderController::class, 'sslcommerzFail']);
    Route::post('/sslcommerz/cancel', [StorefrontOrderController::class, 'sslcommerzCancel']);
    Route::post('/sslcommerz/ipn', [StorefrontOrderController::class, 'sslcommerzIpn']);

    // Customer authentication & account
    Route::post('/auth/register', [StorefrontAuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [StorefrontAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [StorefrontAuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
    Route::post('/auth/reset-password', [StorefrontAuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [StorefrontAuthController::class, 'logout']);
        Route::get('/account/orders', [StorefrontAuthController::class, 'orders']);
        Route::get('/wishlist', [StorefrontAuthController::class, 'wishlist']);
        Route::post('/wishlist', [StorefrontAuthController::class, 'addWishlist']);
        Route::delete('/wishlist/{productId}', [StorefrontAuthController::class, 'removeWishlist']);
    });
});
