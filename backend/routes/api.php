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
});

Route::prefix('flutter')->group(function () {
    // Public auth
    Route::post('/signup', [AuthController::class, 'signup']);
    Route::post('/login', [AuthController::class, 'login']);

    // Public catalog
    Route::get('/main', [BookController::class, 'main']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/search', [BookController::class, 'search']);
    Route::get('/details', [BookController::class, 'details']);

    // Protected routes (Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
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

// Dashboard API - admin only
Route::prefix('dashboard')->group(function () {
    // Books
    Route::get('/books/read', [\App\Http\Controllers\Api\Dashboard\BookController::class, 'read']);
    Route::post('/books/write', [\App\Http\Controllers\Api\Dashboard\BookController::class, 'write']);
    Route::put('/books/update', [\App\Http\Controllers\Api\Dashboard\BookController::class, 'update']);
    Route::post('/books/delete', [\App\Http\Controllers\Api\Dashboard\BookController::class, 'delete']);

    // Orders
    Route::get('/orders/read', [\App\Http\Controllers\Api\Dashboard\OrderController::class, 'read']);
    Route::put('/orders/update', [\App\Http\Controllers\Api\Dashboard\OrderController::class, 'update']);

    // Categories
    Route::get('/categories/read', [\App\Http\Controllers\Api\Dashboard\CategoryController::class, 'read']);
    Route::post('/categories/write', [\App\Http\Controllers\Api\Dashboard\CategoryController::class, 'write']);
    Route::put('/categories/update', [\App\Http\Controllers\Api\Dashboard\CategoryController::class, 'update']);
    Route::post('/categories/delete', [\App\Http\Controllers\Api\Dashboard\CategoryController::class, 'delete']);

    // Users (admin only)
    Route::get('/users/read', [\App\Http\Controllers\Api\Dashboard\UserController::class, 'read']);

    // Authors
    Route::get('/authors/read', [\App\Http\Controllers\Api\Dashboard\AuthorController::class, 'read']);
    Route::post('/authors/write', [\App\Http\Controllers\Api\Dashboard\AuthorController::class, 'write']);
    Route::put('/authors/update', [\App\Http\Controllers\Api\Dashboard\AuthorController::class, 'update']);
    Route::post('/authors/delete', [\App\Http\Controllers\Api\Dashboard\AuthorController::class, 'delete']);
});
