<?php

namespace App\DTOs\Flutter;

use App\Models\Category;
use App\Support\FlutterHelper;

class CategoryDTO
{
    public function __construct(
        public int $id,
        public string $name
    ) {
    }

    public static function fromModel(Category $category, string $language): self
    {
        return new self(
            (int) $category->id,
            (string) FlutterHelper::localized($category, 'name', $language)
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
        ];
    }
}
