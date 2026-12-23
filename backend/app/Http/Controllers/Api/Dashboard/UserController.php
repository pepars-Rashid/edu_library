<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Enums\UserRole;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
            'locale' => ['nullable', 'string'],
        ]);

        $language = FlutterHelper::language($request);

        $query = User::query();

        // Filter by role if provided
        if (!empty($data['role'])) {
            $query->where('role', $data['role']);
        }

        // Search by name or phone
        $search = $data['search'] ?? '';
        if (!empty($search)) {
            $search = '%' . $search . '%';
            $query->where(function ($q) use ($search) {
                $q->where('name_ar', 'like', $search)
                    ->orWhere('name_en', 'like', $search)
                    ->orWhere('phone', 'like', $search);
            });
        }

        $users = $query->select('id', 'name_ar', 'name_en', 'phone', 'role')
            ->orderBy('id')
            ->get();

        return FlutterHelper::success([
            'language' => $language,
            'users' => $users->toArray(),
        ]);
    }

    public function signup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'size:10', 'regex:/^09[0-9]{8}$/D'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        if (User::where('phone', $validated['phone'])->exists()) {
            return FlutterHelper::error('Phone number already exists', 422, [
                'phone' => ['Phone number is already registered.'],
            ]);
        }

        $user = User::create([
            'name' => trim($validated['name']),
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'role' => UserRole::User,
        ]);

        $token = $user->createToken('dashboard', ['*'])->plainTextToken;

        return FlutterHelper::success([
            'user' => [
                'user_id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'role' => $user->role,
            ],
            'token' => $token,
        ], 'Account created successfully', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'size:10', 'regex:/^09[0-9]{8}$/D'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('phone', $validated['phone'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return FlutterHelper::error('Invalid phone or password', 401);
        }

        $token = $user->createToken('dashboard', ['*'])->plainTextToken;

        return FlutterHelper::success([
            'user' => [
                'user_id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'role' => $user->role,
            ],
            'token' => $token,
        ], 'Logged in successfully');
    }
}
