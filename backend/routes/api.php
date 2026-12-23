<?php

use App\Http\Controllers\Api\Dashboard\AuthorController as DashboardAuthorController;
use App\Http\Controllers\Api\Dashboard\BookController as DashboardBookController;
use App\Http\Controllers\Api\Dashboard\CategoryController as DashboardCategoryController;
use App\Http\Controllers\Api\Dashboard\CopyController as DashboardCopyController;
use App\Http\Controllers\Api\Dashboard\OrderController as DashboardOrderController;
use App\Http\Controllers\Api\Dashboard\UserController as DashboardUserController;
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

// Dashboard API - admin only
Route::prefix('dashboard')->middleware(['auth:sanctum', 'admin'])->group(function () {
    // Books
    Route::get('/books/read', [DashboardBookController::class, 'read']);
    Route::post('/books/write', [DashboardBookController::class, 'write']);
    Route::put('/books/update', [DashboardBookController::class, 'update']);
    Route::post('/books/delete', [DashboardBookController::class, 'delete']);

    // Book copies
    Route::get('/copies/read', [DashboardCopyController::class, 'read']);
    Route::post('/copies/write', [DashboardCopyController::class, 'write']);
    Route::post('/copies/delete', [DashboardCopyController::class, 'delete']);

    // Orders
    Route::get('/orders/read', [DashboardOrderController::class, 'read']);
    Route::put('/orders/update', [DashboardOrderController::class, 'update']);

    // Categories
    Route::get('/categories/read', [DashboardCategoryController::class, 'read']);
    Route::post('/categories/write', [DashboardCategoryController::class, 'write']);
    Route::put('/categories/update', [DashboardCategoryController::class, 'update']);
    Route::post('/categories/delete', [DashboardCategoryController::class, 'delete']);

    // Users (admin only)
    Route::get('/users/read', [DashboardUserController::class, 'read']);

    // Authors
    Route::get('/authors/read', [DashboardAuthorController::class, 'read']);
    Route::post('/authors/write', [DashboardAuthorController::class, 'write']);
    Route::put('/authors/update', [DashboardAuthorController::class, 'update']);
    Route::post('/authors/delete', [DashboardAuthorController::class, 'delete']);
});
