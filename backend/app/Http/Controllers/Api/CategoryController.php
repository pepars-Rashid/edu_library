<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\CategoryService;
use App\Support\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string'],
            'name' => ['nullable', 'string'],
            'query' => ['nullable', 'string'],
        ]);

        $language = Helper::language($request);
        $search = $validated['search'] ?? $validated['name'] ?? $validated['query'] ?? null;
        $categories = (new CategoryService())->getAllCategories($language, $search);

        return Helper::success([
            'language' => $language,
            'categories' => $categories,
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
        ]);

        $locale = $validated['locale'] ?? 'en';
        $language = Helper::language($request);

        $categories = (new CategoryService())->listAdminCategories(
            $validated['search'] ?? null,
            $locale
        );

        return Helper::success([
            'language' => $language,
            'categories' => $categories,
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => ['required', 'string', 'max:20'],
            'name_en' => ['required', 'string', 'max:20'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category = (new CategoryService())->createCategory($validated);

        return Helper::success([
            'category' => [
                'id' => $category->id,
                'name_ar' => $category->name_ar,
                'name_en' => $category->name_en,
                'is_active' => (bool) $category->is_active,
            ],
        ], 'Category created successfully', 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name_ar' => ['nullable', 'string', 'max:20'],
            'name_en' => ['nullable', 'string', 'max:20'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category = Category::findOrFail($validated['category_id']);
        $category = (new CategoryService())->updateCategory($category, $validated);

        return Helper::success([
            'category' => [
                'id' => $category->id,
                'name_ar' => $category->name_ar,
                'name_en' => $category->name_en,
                'is_active' => (bool) $category->is_active,
            ],
        ], 'Category updated successfully');
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
        ]);

        $category = Category::findOrFail($validated['category_id']);
        (new CategoryService())->deleteCategory($category);

        return Helper::success([], 'Category deleted successfully');
    }
}
