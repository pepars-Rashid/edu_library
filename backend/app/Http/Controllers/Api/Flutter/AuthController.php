<?php

namespace App\Http\Controllers\Api\Flutter;

use App\Http\Controllers\Controller;
use App\Services\Flutter\AuthService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function signup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => FlutterHelper::phoneRules(true),
            'password' => ['required', 'string', 'min:6'],
        ], FlutterHelper::phoneMessages());

        $result = (new AuthService())->signup($validated);

        return FlutterHelper::success($result, 'Account created successfully', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => FlutterHelper::phoneRules(),
            'password' => ['required', 'string'],
        ], FlutterHelper::phoneMessages());

        $result = (new AuthService())->login($validated);

        return FlutterHelper::success($result, 'Logged in successfully');
    }

    public function logout(Request $request): JsonResponse
    {
        (new AuthService())->logout($request->user());

        return FlutterHelper::success([], 'Logged out successfully');
    }
}
