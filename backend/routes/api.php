<?php

use App\DTOs\UserDTO;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AuthorController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\UserController;
use App\Support\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public auth
Route::post('/signup', [AuthController::class, 'signup']);
Route::post('/login', [AuthController::class, 'login']);

// Authenticated users (any role)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        $user = $request->user();

        return Helper::success([
            'user' => UserDTO::fromModel($user)->toArray(),
        ], null, 200, Helper::language($request));
    });

    Route::post('/logout', [AuthController::class, 'logout']);

    // Catalog
    Route::get('/main', [BookController::class, 'main']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/search', [BookController::class, 'search']);
    Route::get('/details', [BookController::class, 'details']);

    // Favorites
    Route::get('/favorite', [FavoriteController::class, 'index']);
    Route::post('/favorite/add', [FavoriteController::class, 'add']);
    Route::post('/favorite/delete', [FavoriteController::class, 'remove']);

    // Orders (users manage their own; admins may update any order)
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/read', [OrderController::class, 'read']);
    Route::post('/orders/add', [OrderController::class, 'add']);
    Route::match(['put', 'post'], '/orders/update', [OrderController::class, 'update']);
    Route::post('/orders/items/add', [OrderController::class, 'addItem']);
});

// Admin-only routes
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    // Books
    Route::get('/books/read', [BookController::class, 'read']);
    Route::post('/books/write', [BookController::class, 'write']);
    Route::put('/books/update', [BookController::class, 'update']);
    Route::post('/books/delete', [BookController::class, 'delete']);

    // Categories
    Route::get('/categories/read', [CategoryController::class, 'read']);
    Route::post('/categories/write', [CategoryController::class, 'write']);
    Route::put('/categories/update', [CategoryController::class, 'update']);
    Route::post('/categories/delete', [CategoryController::class, 'delete']);

    // Authors
    Route::get('/authors/read', [AuthorController::class, 'read']);
    Route::post('/authors/write', [AuthorController::class, 'write']);
    Route::put('/authors/update', [AuthorController::class, 'update']);
    Route::post('/authors/delete', [AuthorController::class, 'delete']);

    // Users
    Route::get('/users/read', [UserController::class, 'read']);
    Route::post('/users/recharge', [UserController::class, 'recharge']);

    // Orders
    Route::get('/admin/orders/read', [OrderController::class, 'adminRead']);
    Route::post('/orders/complete', [OrderController::class, 'complete']);
});
