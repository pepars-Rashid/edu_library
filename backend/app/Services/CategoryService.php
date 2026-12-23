<?php

namespace App\Services;

use App\DTOs\CategoryDTO;
use App\Exceptions\ApiException;
use App\Models\Category;

class CategoryService
{
    public function getAllCategories(string $language, ?string $search = null): array
    {
        $search = trim((string) $search);

        return Category::query()
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';
                $query->where(function ($sub) use ($term) {
                    $sub->where('name_ar', 'like', $term)
                        ->orWhere('name_en', 'like', $term);
                });
            })
            ->orderBy('id')
            ->get()
            ->map(fn (Category $category) => CategoryDTO::fromModel($category, $language)->toArray())
            ->all();
    }

    public function listAdminCategories(?string $search = null, string $locale = 'en'): array
    {
        $query = Category::query();

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function ($sub) use ($term) {
                $sub->where('name_ar', 'like', $term)
                    ->orWhere('name_en', 'like', $term);
            });
        }

        $column = $locale === 'ar' ? 'name_ar' : 'name_en';

        return $query
            ->orderBy($column)
            ->get(['id', 'name_ar', 'name_en', 'is_active'])
            ->toArray();
    }

    public function createCategory(array $data): Category
    {
        return Category::create([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : true,
        ]);
    }

    public function updateCategory(Category $category, array $data): Category
    {
        $category->update([
            'name_ar' => $data['name_ar'] ?? $category->name_ar,
            'name_en' => $data['name_en'] ?? $category->name_en,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : $category->is_active,
        ]);

        return $category;
    }

    public function deleteCategory(Category $category): void
    {
        if ($category->books()->exists()) {
            throw new ApiException(
                'Cannot delete category because it has existing books.',
                409
            );
        }

        $category->delete();
    }
}
