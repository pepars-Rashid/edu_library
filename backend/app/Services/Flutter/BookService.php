<?php

namespace App\Services\Flutter;

use App\DTOs\Flutter\BookDTO;
use App\Enums\BorrowOrderStatus;
use App\Enums\BorrowingItemStatus;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\Category;
use App\Services\Dashboard\BookCopyService;
use Illuminate\Support\Facades\DB;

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

    public function listAdminBooks(?string $search = null, ?bool $isActive = null): array
    {
        $query = $this->adminBookQuery();

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function ($sub) use ($term) {
                $sub->where('name_ar', 'like', $term)
                    ->orWhere('name_en', 'like', $term)
                    ->orWhere('description_ar', 'like', $term)
                    ->orWhere('description_en', 'like', $term);
            });
        }

        $query->when($isActive !== null, fn ($q) => $q->where('is_active', $isActive));

        return $query
            ->orderBy('id')
            ->get()
            ->map(fn (Book $book) => $this->formatAdminBook($book))
            ->all();
    }

    public function getAdminBook(int $bookId): array
    {
        $book = $this->adminBookQuery()->findOrFail($bookId);

        return $this->formatAdminBook($book);
    }

    public function createAdminBook(array $data, int $copiesCount = 1): array
    {
        $book = DB::transaction(function () use ($data, $copiesCount) {
            $book = Book::create([
                'author_id' => $data['author_id'],
                'category_id' => $data['category_id'],
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'description_ar' => $data['description_ar'],
                'description_en' => $data['description_en'],
                'price' => $data['price'],
                'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null
                    ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                    : true,
            ]);

            if ($copiesCount > 0) {
                (new BookCopyService())->createCopies((int) $book->id, $copiesCount);
            }

            return $book;
        });

        return $this->getAdminBook((int) $book->id);
    }

    public function updateAdminBook(Book $book, array $data): array
    {
        $book->update([
            'name_ar' => $data['name_ar'] ?? $book->name_ar,
            'name_en' => $data['name_en'] ?? $book->name_en,
            'description_ar' => $data['description_ar'] ?? $book->description_ar,
            'description_en' => $data['description_en'] ?? $book->description_en,
            'price' => $data['price'] ?? $book->price,
            'author_id' => $data['author_id'] ?? $book->author_id,
            'category_id' => $data['category_id'] ?? $book->category_id,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : $book->is_active,
        ]);

        return $this->getAdminBook((int) $book->id);
    }

    private function adminBookQuery()
    {
        return Book::query()->withCount([
            'copies',
            'copies as available_copies_count' => function ($query) {
                $query->whereDoesntHave('borrowingItems', function ($itemQuery) {
                    $itemQuery->where('status', BorrowingItemStatus::Reserved->value)
                        ->whereHas('borrowOrder', function ($orderQuery) {
                            $orderQuery->whereIn('status', [
                                BorrowOrderStatus::Preparing->value,
                                BorrowOrderStatus::Received->value,
                            ]);
                        });
                });
            },
        ]);
    }

    private function formatAdminBook(Book $book): array
    {
        return [
            'book_id' => (int) $book->id,
            'author_id' => (int) $book->author_id,
            'category_id' => (int) $book->category_id,
            'name_ar' => $book->name_ar,
            'name_en' => $book->name_en,
            'description_ar' => $book->description_ar,
            'description_en' => $book->description_en,
            'price' => (float) $book->price,
            'is_active' => (bool) $book->is_active,
            'copies_count' => (int) ($book->copies_count ?? $book->copies()->count()),
            'available_copies_count' => (int) ($book->available_copies_count ?? 0),
        ];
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
