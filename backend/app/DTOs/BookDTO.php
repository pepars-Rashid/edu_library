<?php

namespace App\DTOs;

use App\Models\Book;
use App\Support\Helper;

class BookDTO
{
    public function __construct(
        public int $bookId,
        public int $authorId,
        public int $categoryId,
        public string $name,
        public ?string $description,
        public float $price,
        public int $quantity,
        public int $activeQuantity,
        public int $borrowedQuantity,
        public bool $isActive,
        public ?CategoryDTO $category,
        public ?AuthorDTO $author = null
    ) {}

    public static function fromModel(Book $book, string $language, bool $includeAuthor = false): self
    {
        $category = $book->category
            ? CategoryDTO::fromModel($book->category, $language)
            : null;

        $author = $includeAuthor && $book->author
            ? AuthorDTO::fromModel($book->author, $language)
            : null;

        return new self(
            (int) $book->id,
            (int) $book->author_id,
            (int) $book->category_id,
            (string) Helper::localized($book, 'name', $language),
            Helper::localized($book, 'description', $language),
            (float) $book->price,
            (int) $book->quantity,
            (int) $book->active_quantity,
            (int) $book->borrowed_quantity,
            (bool) $book->is_active,
            $category,
            $author
        );
    }

    public function toArray(): array
    {
        $data = [
            'book_id' => $this->bookId,
            'author_id' => $this->authorId,
            'category_id' => $this->categoryId,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'quantity' => $this->quantity,
            'active_quantity' => $this->activeQuantity,
            'borrowed_quantity' => $this->borrowedQuantity,
            'is_active' => $this->isActive,
            'category' => $this->category?->toArray(),
        ];

        if ($this->author !== null) {
            $data['author'] = $this->author->toArray();
        }

        return $data;
    }
}
