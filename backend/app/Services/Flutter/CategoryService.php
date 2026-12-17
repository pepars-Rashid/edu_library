<?php

namespace App\Services\Flutter;

use App\DTOs\Flutter\CategoryDTO;
use App\Models\Category;

class CategoryService
{
    public function getAllCategories(string $language): array
    {
        return Category::orderBy('id')
            ->get()
            ->map(fn (Category $category) => CategoryDTO::fromModel($category, $language)->toArray())
            ->all();
    }
}
