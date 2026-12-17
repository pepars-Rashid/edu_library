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
            'phone' => ['required', 'string', 'max:10', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:6'],
        ], [
            'phone.unique' => 'Phone number already exists',
            'phone.max' => 'Phone number must not exceed 10 characters',
        ]);

        $result = (new AuthService())->signup($validated);

        return FlutterHelper::success($result, 'Account created successfully', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $result = (new AuthService())->login($validated);

        return FlutterHelper::success($result, 'Logged in successfully');
    }

    public function logout(Request $request): JsonResponse
    {
        $jti = $request->attributes->get('auth_jti');
        (new AuthService())->logout($jti !== null ? (string) $jti : null);

        return FlutterHelper::success([], 'Logged out successfully');
    }
}
