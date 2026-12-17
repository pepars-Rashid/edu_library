<?php

namespace App\DTOs\Flutter;

use App\Models\Author;
use App\Support\FlutterHelper;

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
            (string) FlutterHelper::localized($author, 'name', $language),
            FlutterHelper::localized($author, 'bio', $language)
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
