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
        public int $activeQuantity,
        public int $borrowedQuantity,
        public bool $isActive,
        public string $categoryName,
        public ?CategoryDTO $category = null,
        public ?AuthorDTO $author = null
    ) {}

    public static function fromModel(Book $book, string $language, bool $includeAuthor = false): self
    {
        return new self(
            (int) $book->id,
            (int) $book->author_id,
            (int) $book->category_id,
            (string) (Helper::localized($book, 'name', $language) ?? ''),
            Helper::localized($book, 'description', $language),
            (float) $book->price,
            (int) $book->active_quantity,
            (int) $book->borrowed_quantity,
            (bool) $book->is_active,
            (string) ($book->category ? Helper::localized($book->category, 'name', $language) : ''),
            $book->category ? CategoryDTO::fromModel($book->category, $language) : null,
            $includeAuthor && $book->author ? AuthorDTO::fromModel($book->author, $language) : null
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
            'active_quantity' => $this->activeQuantity,
            'borrowed_quantity' => $this->borrowedQuantity,
            'is_active' => $this->isActive,
            'category_name' => $this->categoryName,
            'category' => $this->category?->toArray(),
        ];

        if ($this->author !== null) {
            $data['author'] = $this->author->toArray();
        }

        return $data;
    }
}
