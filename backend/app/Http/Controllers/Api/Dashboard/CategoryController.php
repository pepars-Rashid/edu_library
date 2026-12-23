<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'string'],
        ]);

        $locale = $validated['locale'] ?? 'en';
        $language = FlutterHelper::language($request);

        $categories = Category::when($locale === 'ar', function ($q) {
            $q->orderBy('name_ar');
        })->when($locale !== 'ar', function ($q) {
            $q->orderBy('name_en');
        })->get(['id', 'name_ar', 'name_en', 'is_active']);

        return FlutterHelper::success([
            'language' => $language,
            'categories' => $categories->toArray(),
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => ['required', 'string', 'max:50'],
            'name_en' => ['required', 'string', 'max:50'],
        ]);

        $category = Category::create([
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'],
            'is_active' => true,
        ]);

        return FlutterHelper::success([
            'category' => [
                'id' => $category->id,
                'name_ar' => $category->name_ar,
                'name_en' => $category->name_en,
            ],
        ], 'Category created successfully', 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name_ar' => ['nullable', 'string', 'max:50'],
            'name_en' => ['nullable', 'string', 'max:50'],
        ]);

        $category = Category::findOrFail($validated['category_id']);

        $category->update([
            'name_ar' => $validated['name_ar'] ?? $category->name_ar,
            'name_en' => $validated['name_en'] ?? $category->name_en,
        ]);

        return FlutterHelper::success([
            'category' => [
                'id' => $category->id,
                'name_ar' => $category->name_ar,
                'name_en' => $category->name_en,
            ],
        ], 'Category updated successfully');
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
        ]);

        $category = Category::findOrFail($validated['category_id']);
        $category->delete();

        return FlutterHelper::success([], 'Category deleted successfully');
    }
}