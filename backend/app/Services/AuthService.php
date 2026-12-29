<?php

namespace App\Services;

use App\DTOs\UserDTO;
use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    private const TOKEN_TTL_DAYS = 7;

    public function signup(array $data): array
    {
        $phone = (string) $data['phone'];

        if (User::where('phone', $phone)->exists()) {
            throw new ApiException('Phone number already exists', 422, [
                'phone' => ['Phone number is already registered.'],
            ]);
        }

        try {
            return DB::transaction(function () use ($data, $phone) {
                $user = User::create([
                    'name' => trim((string) $data['name']),
                    'phone' => $phone,
                    'password' => Hash::make((string) $data['password']),
                    'role' => UserRole::User,
                    'deposit' => 0,
                ]);

                return $this->buildAuthResult($user);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new ApiException('Phone number already exists', 422, [
                    'phone' => ['Phone number is already registered.'],
                ]);
            }

            throw $e;
        }
    }

    public function login(array $data): array
    {
        $phone = (string) $data['phone'];
        $user = User::where('phone', $phone)->first();

        if (! $user || ! Hash::check((string) $data['password'], $user->password)) {
            throw new ApiException('Invalid phone or password', 401);
        }

        return $this->buildAuthResult($user);
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    private function buildAuthResult(User $user): array
    {
        $newToken = $user->createToken(
            'api',
            ['*'],
            now()->addDays(self::TOKEN_TTL_DAYS)
        );

        return [
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => self::TOKEN_TTL_DAYS * 24 * 60 * 60,
            'user' => UserDTO::fromModel($user)->toArray(),
        ];
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'unique')
            || str_contains($message, 'duplicate')
            || (string) $e->getCode() === '23000';
    }
}
