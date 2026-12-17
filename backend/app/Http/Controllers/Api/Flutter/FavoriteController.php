<?php

namespace App\Http\Controllers\Api\Flutter;

use App\Http\Controllers\Controller;
use App\Services\Flutter\FavoriteService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);
        $favorites = (new FavoriteService())->getFavorites($userId, $language);

        return FlutterHelper::success([
            'language' => $language,
            'favorites' => $favorites,
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = FlutterHelper::userId($request);
        (new FavoriteService())->addFavorite($userId, (int) $validated['book_id']);

        return FlutterHelper::success([], 'Book added to favorites');
    }

    public function remove(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = FlutterHelper::userId($request);
        (new FavoriteService())->removeFavorite($userId, (int) $validated['book_id']);

        return FlutterHelper::success([], 'Book removed from favorites');
    }
}
