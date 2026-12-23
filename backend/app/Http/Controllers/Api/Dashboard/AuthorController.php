<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthorController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'string'],
        ]);

        $locale = $validated['locale'] ?? 'en';
        $language = FlutterHelper::language($request);

        $authors = Author::when($locale === 'ar', function ($q) {
            $q->orderBy('name_ar');
        })->when($locale !== 'ar', function ($q) {
            $q->orderBy('name_en');
        })->get(['id', 'name_ar', 'name_en', 'bio_ar', 'bio_en']);

        return FlutterHelper::success([
            'language' => $language,
            'authors' => $authors->toArray(),
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => ['required', 'string', 'max:50'],
            'name_en' => ['required', 'string', 'max:50'],
            'bio_ar' => ['required', 'string', 'max:1000'],
            'bio_en' => ['required', 'string', 'max:1000'],
        ]);

        $author = Author::create([
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'],
            'bio_ar' => $validated['bio_ar'],
            'bio_en' => $validated['bio_en'],
        ]);

        return FlutterHelper::success([
            'author' => [
                'id' => $author->id,
                'name_ar' => $author->name_ar,
                'name_en' => $author->name_en,
                'bio_ar' => $author->bio_ar,
                'bio_en' => $author->bio_en,
            ],
        ], 'Author created successfully', 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'author_id' => ['required', 'integer', 'exists:authors,id'],
            'name_ar' => ['nullable', 'string', 'max:50'],
            'name_en' => ['nullable', 'string', 'max:50'],
            'bio_ar' => ['nullable', 'string', 'max:1000'],
            'bio_en' => ['nullable', 'string', 'max:1000'],
        ]);

        $author = Author::findOrFail($validated['author_id']);

        $author->update([
            'name_ar' => $validated['name_ar'] ?? $author->name_ar,
            'name_en' => $validated['name_en'] ?? $author->name_en,
            'bio_ar' => $validated['bio_ar'] ?? $author->bio_ar,
            'bio_en' => $validated['bio_en'] ?? $author->bio_en,
        ]);

        return FlutterHelper::success([
            'author' => [
                'id' => $author->id,
                'name_ar' => $author->name_ar,
                'name_en' => $author->name_en,
                'bio_ar' => $author->bio_ar,
                'bio_en' => $author->bio_en,
            ],
        ], 'Author updated successfully');
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'author_id' => ['required', 'integer', 'exists:authors,id'],
        ]);

        $author = Author::findOrFail($validated['author_id']);

        if ($author->books()->exists()) {
            return FlutterHelper::error(
                'Cannot delete author because they have existing books.',
                409
            );
        }

        $author->delete();

        return FlutterHelper::success([], 'Author deleted successfully');
    }
}
