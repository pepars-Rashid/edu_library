<?php

use Illuminate\Support\Facades\Route;

Route::view('/dashboard/books', 'pages.dashboard')
    ->name('dashboard');

Route::view('/dashboard/orders', 'pages.orders.index')
    ->name('orders.index');

Route::view('/dashboard/categories', 'pages.categories.index')
    ->name('categories.index');