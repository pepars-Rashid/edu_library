<?php

namespace App\Http\Controllers\Api\Flutter;

use App\Http\Controllers\Controller;
use App\Services\Flutter\CategoryService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $language = FlutterHelper::language($request);
        $categories = (new CategoryService())->getAllCategories($language);

        return FlutterHelper::success([
            'language' => $language,
            'categories' => $categories,
        ]);
    }
}
