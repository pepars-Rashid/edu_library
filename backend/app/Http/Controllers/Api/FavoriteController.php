<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FavoriteService;
use App\Support\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $favorites = (new FavoriteService)->getFavorites($userId, $language);

        return Helper::success([
            'favorites' => $favorites,
        ], null, 200, $language);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = Helper::userId($request);
        (new FavoriteService)->addFavorite($userId, (int) $validated['book_id']);

        return Helper::success([], 'Book added to favorites', 200, Helper::language($request));
    }

    public function remove(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = Helper::userId($request);
        (new FavoriteService)->removeFavorite($userId, (int) $validated['book_id']);

        return Helper::success([], 'Book removed from favorites', 200, Helper::language($request));
    }
}
