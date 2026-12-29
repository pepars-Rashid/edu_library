<?php

namespace App\Services;

use App\DTOs\BookDTO;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\Category;

class BookService
{
    public function getMainBooks(string $language, bool $availableOnly = false): array
    {
        return Book::with(['category'])
            ->where('is_active', true)
            ->when($availableOnly, fn ($q) => $q->where('active_quantity', '>', 0))
            ->orderBy('id')
            ->get()
            ->map(fn (Book $book) => BookDTO::fromModel($book, $language)->toArray())
            ->all();
    }

    public function searchBooks(
        string $language,
        ?int $categoryId = null,
        ?string $query = null,
        ?string $categoryName = null,
        bool $availableOnly = false
    ): array {
        if ($categoryId !== null && ! Category::whereKey($categoryId)->exists()) {
            throw new ApiException('Category not found', 404);
        }

        $query = $query !== null ? trim($query) : null;
        $categoryName = $categoryName !== null ? trim($categoryName) : null;

        $books = Book::with(['category'])
            ->where('is_active', true)
            ->when($availableOnly, fn ($q) => $q->where('active_quantity', '>', 0))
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

    public function listAdminBooks(?string $search = null, ?bool $isActive = null, bool $availableOnly = false): array
    {
        $query = Book::query();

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
        $query->when($availableOnly, fn ($q) => $q->where('active_quantity', '>', 0));

        return $query
            ->orderBy('id')
            ->get()
            ->map(fn (Book $book) => $this->formatAdminBook($book))
            ->all();
    }

    public function getAdminBook(int $bookId): array
    {
        $book = Book::find($bookId);

        if (! $book) {
            throw new ApiException('Book not found by ID', 404);
        }

        return $this->formatAdminBook($book);
    }

    public function createAdminBook(array $data): array
    {
        $quantityProvided = array_key_exists('quantity', $data) && $data['quantity'] !== null;
        $activeProvided = array_key_exists('active_quantity', $data) && $data['active_quantity'] !== null;

        $activeQuantity = $activeProvided
            ? (int) $data['active_quantity']
            : ($quantityProvided ? (int) $data['quantity'] : 1);
        $totalQuantity = $quantityProvided
            ? max((int) $data['quantity'], $activeQuantity)
            : $activeQuantity;

        $book = Book::create([
            'author_id' => $data['author_id'],
            'category_id' => $data['category_id'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'description_ar' => $data['description_ar'],
            'description_en' => $data['description_en'],
            'price' => $data['price'],
            'quantity' => $totalQuantity,
            'active_quantity' => $activeQuantity,
            'borrowed_quantity' => 0,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : true,
        ]);

        return $this->getAdminBook((int) $book->id);
    }

    public function updateAdminBook(Book $book, array $data): array
    {
        $borrowedQuantity = (int) $book->borrowed_quantity;

        if (array_key_exists('active_quantity', $data) && $data['active_quantity'] !== null) {
            $activeQuantity = (int) $data['active_quantity'];
            $totalQuantity = $activeQuantity + $borrowedQuantity;
        } elseif (array_key_exists('quantity', $data) && $data['quantity'] !== null) {
            $totalQuantity = max((int) $data['quantity'], $borrowedQuantity);
            $activeQuantity = $totalQuantity - $borrowedQuantity;
        } else {
            $activeQuantity = (int) $book->active_quantity;
            $totalQuantity = $activeQuantity + $borrowedQuantity;
        }

        $book->update([
            'name_ar' => $data['name_ar'] ?? $book->name_ar,
            'name_en' => $data['name_en'] ?? $book->name_en,
            'description_ar' => $data['description_ar'] ?? $book->description_ar,
            'description_en' => $data['description_en'] ?? $book->description_en,
            'price' => $data['price'] ?? $book->price,
            'author_id' => $data['author_id'] ?? $book->author_id,
            'category_id' => $data['category_id'] ?? $book->category_id,
            'quantity' => $totalQuantity,
            'active_quantity' => $activeQuantity,
            'borrowed_quantity' => $borrowedQuantity,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : $book->is_active,
        ]);

        return $this->getAdminBook((int) $book->id);
    }

    public function deleteAdminBook(Book $book): void
    {
        if ($book->borrowingItems()->exists()) {
            throw new ApiException(
                'Cannot delete book because it has borrowing history. Set is_active to false instead.',
                409
            );
        }

        $book->delete();
    }

    public function getBookDetails(int $bookId, string $language): array
    {
        $book = Book::with(['author', 'category'])->find($bookId);

        if (! $book) {
            throw new ApiException('Book not found by ID', 404);
        }

        return BookDTO::fromModel($book, $language, true)->toArray();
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
            'quantity' => (int) $book->quantity,
            'active_quantity' => (int) $book->active_quantity,
            'borrowed_quantity' => (int) $book->borrowed_quantity,
            'is_active' => (bool) $book->is_active,
        ];
    }
}
