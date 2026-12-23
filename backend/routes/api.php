<?php

use App\Http\Controllers\Api\Flutter\AuthController;
use App\Http\Controllers\Api\Flutter\BookController;
use App\Http\Controllers\Api\Flutter\CategoryController;
use App\Http\Controllers\Api\Flutter\FavoriteController;
use App\Http\Controllers\Api\Flutter\OrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/hello', function () {
    return response()->json([
        'message' => 'Hello from Laravel!',
    ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->middleware('auth:sanctum');

Route::prefix('flutter')->group(function () {
    // Public auth
    Route::post('/signup', [AuthController::class, 'signup']);
    Route::post('/login', [AuthController::class, 'login']);

    // Protected routes (Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        // Catalog
        Route::get('/main', [BookController::class, 'main']);
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/search', [BookController::class, 'search']);
        Route::get('/details', [BookController::class, 'details']);

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::get('/favorite', [FavoriteController::class, 'index']);
        Route::post('/favorite/add', [FavoriteController::class, 'add']);
        Route::post('/favorite/delete', [FavoriteController::class, 'remove']);

        Route::get('/order', [OrderController::class, 'index']);
        Route::get('/order/read', [OrderController::class, 'read']);
        Route::post('/order/add', [OrderController::class, 'add']);
        Route::post('/order/update', [OrderController::class, 'update']);
        Route::post('/order/items/add', [OrderController::class, 'update']);
        Route::post('/order/cancel', [OrderController::class, 'cancel']);
    });
});
