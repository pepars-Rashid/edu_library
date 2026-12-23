<?php

use Illuminate\Support\Facades\Route;

// books table route
Route::get('/dashboard/books', function () {
    return view('pages.books.index', [
        'books' => collect(config('books.list'))
    ]);
})->name('books.index');

// create new book route
Route::view('/dashboard/books/create', 'pages.books.create')
    ->name('books.create');

// book details route
Route::get('/dashboard/books/{book}', function (string $book) {
    $item = collect(config('books.list'))->firstWhere('id', (int) $book);

    abort_if($item === null, 404);

    return view('pages.books.show', ['book' => $item]);
})->name('books.show')->where('book', '[0-9]+');











Route::view('/dashboard/orders', 'pages.orders.index')
    ->name('orders.index');

Route::view('/dashboard/categories', 'pages.categories.index')
    ->name('categories.index');

Route::view('/dashboard/authors', 'pages.categories.index')
    ->name('categories.index');