<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\DTOs\Flutter\BookDTO;
use App\Enums\BorrowOrderStatus;
use App\Enums\BorrowingItemStatus;
use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Services\Flutter\BookService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BookController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string'],
            'locale' => ['nullable', 'string'],
        ]);

        $locale = $validated['locale'] ?? 'en';
        $language = FlutterHelper::language($request);

        $query = $validated['search'] ?? null;

        $books = (new BookService())->searchBooks(
            $language,
            null,
            $query !== null ? trim($query) : null,
            null
        );

        return FlutterHelper::success([
            'language' => $language,
            'books' => $books,
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_ar' => ['required', 'string', 'max:200'],
            'title_en' => ['required', 'string', 'max:200'],
            'description_ar' => ['required', 'string'],
            'description_en' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'author_id' => ['required', 'integer', 'exists:authors,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
        ]);

        $book = Book::create([
            'name_ar' => $validated['title_ar'],
            'name_en' => $validated['title_en'],
            'description_ar' => $validated['description_ar'],
            'description_en' => $validated['description_en'],
            'price' => $validated['price'],
            'author_id' => $validated['author_id'],
            'category_id' => $validated['category_id'],
            'is_active' => true,
        ]);

        $dto = BookDTO::fromModel($book, $validated['locale'] ?? 'en');

        return FlutterHelper::success([
            'book' => $dto->toArray(),
        ], 'Book created successfully', 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'title_ar' => ['nullable', 'string', 'max:200'],
            'title_en' => ['nullable', 'string', 'max:200'],
            'description_ar' => ['nullable', 'string'],
            'description_en' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            // Note: author_id was missing in original spec, adding it now
            'author_id' => ['nullable', 'integer', 'exists:authors,id'],
        ]);

        $book = Book::findOrFail($validated['book_id']);

        $book->update([
            'name_ar' => $validated['title_ar'] ?? $book->name_ar,
            'name_en' => $validated['title_en'] ?? $book->name_en,
            'description_ar' => $validated['description_ar'] ?? $book->description_ar,
            'description_en' => $validated['description_en'] ?? $book->description_en,
            'price' => $validated['price'] ?? $book->price,
            'author_id' => $validated['author_id'] ?? $book->author_id,
            'category_id' => $validated['category_id'] ?? $book->category_id,
        ]);

        $dto = BookDTO::fromModel($book, $validated['locale'] ?? 'en');

        return FlutterHelper::success([
            'book' => $dto->toArray(),
        ], 'Book updated successfully');
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
        ]);

        $book = Book::findOrFail($validated['book_id']);
        $book->delete();

        return FlutterHelper::success([], 'Book deleted successfully');
    }
}