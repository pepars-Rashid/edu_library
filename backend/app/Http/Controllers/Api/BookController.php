<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Services\BookService;
use App\Support\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function main(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'available_only' => ['nullable', 'boolean'],
        ]);

        $availableOnly = array_key_exists('available_only', $validated) && $validated['available_only'] !== null
            ? filter_var($validated['available_only'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $language = Helper::language($request);
        $books = (new BookService)->getMainBooks($language, $availableOnly);

        return Helper::success([
            'language' => $language,
            'books' => $books,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'min:1'],
            'query' => ['nullable', 'string'],
            'name' => ['nullable', 'string'],
            'category_name' => ['nullable', 'string'],
            'available_only' => ['nullable', 'boolean'],
        ]);

        $availableOnly = array_key_exists('available_only', $validated) && $validated['available_only'] !== null
            ? filter_var($validated['available_only'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $language = Helper::language($request);

        $books = (new BookService)->searchBooks(
            $language,
            isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            $validated['query'] ?? $validated['name'] ?? null,
            $validated['category_name'] ?? null,
            $availableOnly
        );

        return Helper::success([
            'language' => $language,
            'books' => $books,
        ]);
    }

    public function details(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
        ]);

        $language = Helper::language($request);
        $book = (new BookService)->getBookDetails((int) $validated['book_id'], $language);

        return Helper::success([
            'language' => $language,
            'book' => $book,
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'available_only' => ['nullable', 'boolean'],
        ]);

        $isActive = null;
        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $isActive = filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        $availableOnly = array_key_exists('available_only', $validated) && $validated['available_only'] !== null
            ? filter_var($validated['available_only'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $books = (new BookService)->listAdminBooks(
            $validated['search'] ?? null,
            $isActive,
            $availableOnly
        );

        return Helper::success([
            'books' => $books,
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['required', 'string', 'max:200'],
            'description_ar' => ['required', 'string', 'max:1000'],
            'description_en' => ['required', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0'],
            'author_id' => ['required', 'integer', 'exists:authors,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'active_quantity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $book = (new BookService)->createAdminBook($validated);

        return Helper::success([
            'book' => $book,
        ], 'Book created successfully', 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'name_en' => ['nullable', 'string', 'max:200'],
            'description_ar' => ['nullable', 'string', 'max:1000'],
            'description_en' => ['nullable', 'string', 'max:1000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'author_id' => ['nullable', 'integer', 'exists:authors,id'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'active_quantity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $book = Book::findOrFail($validated['book_id']);
        $book = (new BookService)->updateAdminBook($book, $validated);

        return Helper::success([
            'book' => $book,
        ], 'Book updated successfully');
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
        ]);

        $book = Book::findOrFail($validated['book_id']);
        (new BookService)->deleteAdminBook($book);

        return Helper::success([], 'Book deleted successfully');
    }
}
