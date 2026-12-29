<?php

namespace App\Http\Controllers\Api;

use App\DTOs\UserDTO;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserService;
use App\Support\Helper;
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

        $language = Helper::language($request);

        $query = User::query();

        if (! empty($data['role'])) {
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

        $users = $query->select('id', 'name', 'phone', 'role', 'deposit')
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => UserDTO::fromModel($user)->toArray())
            ->all();

        return Helper::success([
            'language' => $language,
            'users' => $users,
        ]);
    }

    public function recharge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        $user = (new UserService)->rechargeDeposit(
            (int) $validated['user_id'],
            $validated['amount']
        );

        return Helper::success(['user' => $user], 'Deposit recharged successfully');
    }
}
