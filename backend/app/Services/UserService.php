<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\Helper;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function rechargeDeposit(int $userId, float|int|string $amount): array
    {
        $amountCents = Helper::toCents($amount);

        if ($amountCents <= 0) {
            throw new ApiException('Amount must be greater than 0', 422, [
                'amount' => ['Amount must be greater than 0'],
            ]);
        }

        return DB::transaction(function () use ($userId, $amountCents): array {
            $user = User::whereKey($userId)->lockForUpdate()->first();

            if (! $user) {
                throw new ApiException('User not found by ID', 404);
            }

            if ($user->isAdmin()) {
                throw new ApiException('Admin accounts cannot be recharged', 422, [
                    'user_id' => ['Admin accounts have no deposit'],
                ]);
            }

            $newDepositCents = Helper::toCents($user->deposit ?? 0) + $amountCents;
            $user->deposit = Helper::fromCents($newDepositCents);
            $user->save();

            $role = $user->role instanceof UserRole ? $user->role->value : (int) $user->role;

            return [
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'phone' => (string) $user->phone,
                'role' => $role,
                'deposit' => (float) $user->deposit,
                'added_amount' => Helper::fromCents($amountCents),
            ];
        });
    }
}
