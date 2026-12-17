<?php

namespace App\Services\Flutter;

use App\DTOs\Flutter\BookDTO;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\User;
use Illuminate\Database\QueryException;

class FavoriteService
{
    public function getFavorites(int $userId, string $language): array
    {
        $user = User::find($userId);

        if (!$user) {
            throw new ApiException('User not found', 404);
        }

        return $user->favoriteBooks()
            ->with('category')
            ->orderByDesc('favorite_books.created_at')
            ->get()
            ->map(fn (Book $book) => BookDTO::fromModel($book, $language)->toArray())
            ->all();
    }

    public function addFavorite(int $userId, int $bookId): void
    {
        $user = User::find($userId);
        if (!$user) {
            throw new ApiException('User not found', 404);
        }

        $book = Book::find($bookId);
        if (!$book) {
            throw new ApiException('Book not found by ID', 404);
        }

        if ($user->favoriteBooks()->where('books.id', $bookId)->exists()) {
            throw new ApiException('Book already in favorites', 409);
        }

        try {
            $user->favoriteBooks()->attach($bookId);
        } catch (QueryException $e) {
            $message = strtolower($e->getMessage());
            if (str_contains($message, 'unique') || str_contains($message, 'duplicate') || str_contains($message, 'constraint')) {
                throw new ApiException('Book already in favorites', 409);
            }

            throw $e;
        }
    }

    public function removeFavorite(int $userId, int $bookId): void
    {
        $user = User::find($userId);
        if (!$user) {
            throw new ApiException('User not found', 404);
        }

        $book = Book::find($bookId);
        if (!$book) {
            throw new ApiException('Book not found by ID', 404);
        }

        $detached = $user->favoriteBooks()->detach($bookId);

        if ($detached === 0) {
            throw new ApiException('Book not in favorites', 404);
        }
    }
}
