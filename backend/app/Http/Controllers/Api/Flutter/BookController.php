<?php

namespace App\Http\Controllers\Api\Flutter;

use App\Http\Controllers\Controller;
use App\Services\Flutter\BookService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function main(Request $request): JsonResponse
    {
        $language = FlutterHelper::language($request);
        $books = (new BookService())->getMainBooks($language);

        return FlutterHelper::success([
            'language' => $language,
            'books' => $books,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'min:1'],
            'query' => ['nullable', 'string'],
            'name' => ['nullable', 'string'],
            'category_name' => ['nullable', 'string'],
        ]);

        $language = FlutterHelper::language($request);

        $books = (new BookService())->searchBooks(
            $language,
            isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            $validated['query'] ?? $validated['name'] ?? null,
            $validated['category_name'] ?? null
        );

        return FlutterHelper::success([
            'language' => $language,
            'books' => $books,
        ]);
    }

    public function details(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
        ]);

        $language = FlutterHelper::language($request);
        $book = (new BookService())->getBookDetails((int) $validated['book_id'], $language);

        return FlutterHelper::success([
            'language' => $language,
            'book' => $book,
        ]);
    }
}
