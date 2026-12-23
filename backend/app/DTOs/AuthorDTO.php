<?php

namespace App\DTOs;

use App\Models\Author;
use App\Support\Helper;

class AuthorDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $bio
    ) {
    }

    public static function fromModel(Author $author, string $language): self
    {
        return new self(
            (int) $author->id,
            (string) Helper::localized($author, 'name', $language),
            Helper::localized($author, 'bio', $language)
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'bio' => $this->bio,
        ];
    }
}
