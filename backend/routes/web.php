<?php

use Illuminate\Support\Facades\Route;

Route::get('dashboard/books', function () {
        $books = [
        ['id' => 1,  'name' => 'The Pragmatic Programmer', 'category' => 'Software',  'author' => 'Andrew Hunt',       'copies' => 12, 'price' => 39.99],
        ['id' => 2,  'name' => 'Clean Code',               'category' => 'Software',  'author' => 'Robert C. Martin',  'copies' => 8,  'price' => 42.50],
        ['id' => 3,  'name' => 'Dune',                     'category' => 'Fiction',   'author' => 'Frank Herbert',     'copies' => 3,  'price' => 18.99],
        ['id' => 4,  'name' => 'Sapiens',                  'category' => 'History',   'author' => 'Yuval Noah Harari', 'copies' => 0,  'price' => 24.00],
        ['id' => 5,  'name' => 'The Hobbit',               'category' => 'Fantasy',   'author' => 'J.R.R. Tolkien',    'copies' => 15, 'price' => 14.95],
        ['id' => 6,  'name' => 'Designing Data-Intensive Applications', 'category' => 'Software', 'author' => 'Martin Kleppmann', 'copies' => 5, 'price' => 54.99],
        ['id' => 7,  'name' => '1984',                     'category' => 'Fiction',   'author' => 'George Orwell',     'copies' => 22, 'price' => 12.99],
        ['id' => 8,  'name' => 'Thinking, Fast and Slow', 'category' => 'Psychology','author' => 'Daniel Kahneman',   'copies' => 7,  'price' => 21.00],
    ];

    return view('pages.dashboard', compact('books'));
})->name('dashboard');

Route::view('/dashboard/orders', 'pages.orders.index')
    ->name('orders.index');

Route::view('/dashboard/categories', 'pages.categories.index')
    ->name('categories.index');