<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Services\AuthorService;
use App\Support\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthorController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
        ]);

        $locale = $validated['locale'] ?? 'en';
        $language = Helper::language($request);

        $authors = (new AuthorService())->listAuthors(
            $locale,
            $validated['search'] ?? null
        );

        return Helper::success([
            'language' => $language,
            'authors' => $authors,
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

        $author = (new AuthorService())->createAuthor($validated);

        return Helper::success([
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
        $author = (new AuthorService())->updateAuthor($author, $validated);

        return Helper::success([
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
        (new AuthorService())->deleteAuthor($author);

        return Helper::success([], 'Author deleted successfully');
    }
}
