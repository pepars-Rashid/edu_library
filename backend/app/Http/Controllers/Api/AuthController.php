<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use App\Support\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function signup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => Helper::phoneRules(true),
            'password' => ['required', 'string', 'min:6'],
        ], Helper::phoneMessages());

        $result = (new AuthService)->signup($validated);

        return Helper::success($result, 'Account created successfully', 201, Helper::language($request));
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => Helper::phoneRules(),
            'password' => ['required', 'string'],
        ], Helper::phoneMessages());

        $result = (new AuthService)->login($validated);

        return Helper::success($result, 'Logged in successfully', 200, Helper::language($request));
    }

    public function logout(Request $request): JsonResponse
    {
        (new AuthService)->logout($request->user());

        return Helper::success([], 'Logged out successfully', 200, Helper::language($request));
    }
}
