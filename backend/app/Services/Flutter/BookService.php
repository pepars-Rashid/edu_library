<?php

namespace App\Services\Flutter;

use App\DTOs\Flutter\BookDTO;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\Category;

class BookService
{
    public function getMainBooks(string $language): array
    {
        return Book::with(['category'])
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (Book $book) => BookDTO::fromModel($book, $language)->toArray())
            ->all();
    }

    public function searchBooks(
        string $language,
        ?int $categoryId = null,
        ?string $query = null,
        ?string $categoryName = null
    ): array {
        if ($categoryId !== null && !Category::whereKey($categoryId)->exists()) {
            throw new ApiException('Category not found', 404);
        }

        $query = $query !== null ? trim($query) : null;
        $categoryName = $categoryName !== null ? trim($categoryName) : null;

        $books = Book::with(['category'])
            ->where('is_active', true)
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->when($query !== null && $query !== '', function ($q) use ($query) {
                $term = '%'.$query.'%';

                $q->where(function ($sub) use ($term) {
                    $sub->where('name_ar', 'like', $term)
                        ->orWhere('name_en', 'like', $term)
                        ->orWhereHas('category', function ($categoryQuery) use ($term) {
                            $categoryQuery->where('name_ar', 'like', $term)
                                ->orWhere('name_en', 'like', $term);
                        });
                });
            })
            ->when($categoryName !== null && $categoryName !== '', function ($q) use ($categoryName) {
                $term = '%'.$categoryName.'%';

                $q->whereHas('category', function ($categoryQuery) use ($term) {
                    $categoryQuery->where('name_ar', 'like', $term)
                        ->orWhere('name_en', 'like', $term);
                });
            })
            ->orderBy('id')
            ->get();

        return $books
            ->map(fn (Book $book) => BookDTO::fromModel($book, $language)->toArray())
            ->all();
    }

    public function getBookDetails(int $bookId, string $language): array
    {
        $book = Book::with(['author', 'category'])->find($bookId);

        if (!$book) {
            throw new ApiException('Book not found by ID', 404);
        }

        return BookDTO::fromModel($book, $language, true)->toArray();
    }
}
