<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Services\Flutter\BookService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isActive = null;
        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $isActive = filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        $books = (new BookService())->listAdminBooks(
            $validated['search'] ?? null,
            $isActive
        );

        return FlutterHelper::success([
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
            'is_active' => ['nullable', 'boolean'],
            'copies_count' => ['nullable', 'integer', 'min:0', 'max:500'],
        ]);

        $copiesCount = array_key_exists('copies_count', $validated) && $validated['copies_count'] !== null
            ? (int) $validated['copies_count']
            : 1;

        $book = (new BookService())->createAdminBook($validated, $copiesCount);

        return FlutterHelper::success([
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
            'is_active' => ['nullable', 'boolean'],
        ]);

        $book = Book::findOrFail($validated['book_id']);
        $book = (new BookService())->updateAdminBook($book, $validated);

        return FlutterHelper::success([
            'book' => $book,
        ], 'Book updated successfully');
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
        ]);

        $book = Book::findOrFail($validated['book_id']);

        if ($book->copies()->whereHas('borrowingItems')->exists()) {
            return FlutterHelper::error(
                'Cannot delete book because its copies have borrowing history. Set is_active to false instead.',
                409
            );
        }

        $book->delete();

        return FlutterHelper::success([], 'Book deleted successfully');
    }
}
