<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['nullable', 'integer', Rule::enum(UserRole::class)],
            'search' => ['nullable', 'string'],
        ]);

        $language = FlutterHelper::language($request);

        $query = User::query();

        if (!empty($data['role'])) {
            $query->where('role', (int) $data['role']);
        }

        $search = trim((string) ($data['search'] ?? ''));
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('phone', 'like', $term);
            });
        }

        $users = $query->select('id', 'name', 'phone', 'role')
            ->orderBy('id')
            ->get();

        return FlutterHelper::success([
            'language' => $language,
            'users' => $users->toArray(),
        ]);
    }
}
