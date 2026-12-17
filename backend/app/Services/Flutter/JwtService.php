<?php

namespace App\Services\Flutter;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\User;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JwtService
{
    private string $secret;

    private int $ttl;

    private string $algorithm;

    public function __construct()
    {
        $this->secret = (string) config('jwt.secret');
        $this->ttl = (int) config('jwt.ttl', 10080);
        $this->algorithm = (string) config('jwt.algorithm', 'HS256');
    }

    /**
     * Create a JWT containing user_id, name, role and phone (never password).
     * The token id (jti) is stored in personal_access_tokens so logout can revoke it.
     */
    public function issueToken(User $user): array
    {
        $now = time();
        $jti = (string) Str::uuid();
        $expiresAt = now()->addMinutes($this->ttl);
        $role = $user->role instanceof UserRole ? $user->role->value : (int) $user->role;

        $payload = [
            'iss' => (string) config('jwt.issuer'),
            'sub' => (string) $user->id,
            'user_id' => (int) $user->id,
            'name' => $user->name,
            'role' => $role,
            'phone' => $user->phone,
            'jti' => $jti,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $expiresAt->getTimestamp(),
        ];

        $token = JWT::encode($payload, $this->secret, $this->algorithm);

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'flutter-jwt',
            'token' => $this->hashJti($jti),
            'abilities' => json_encode(['*']),
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $this->ttl * 60,
        ];
    }

    /**
     * Verify a JWT and make sure it has not been revoked.
     */
    public function authenticate(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret, $this->algorithm));
        } catch (ExpiredException $e) {
            throw new ApiException('Token has expired', 401);
        } catch (\Throwable $e) {
            throw new ApiException('Invalid token', 401);
        }

        $claims = (array) $decoded;
        $userId = $claims['user_id'] ?? null;
        $jti = $claims['jti'] ?? null;

        if (!$userId || !$jti) {
            throw new ApiException('Invalid token payload', 401);
        }

        $record = DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $userId)
            ->where('token', $this->hashJti((string) $jti))
            ->first();

        if (!$record) {
            throw new ApiException('Token has been revoked or is invalid', 401);
        }

        if ($record->expires_at !== null && strtotime((string) $record->expires_at) < time()) {
            throw new ApiException('Token has expired', 401);
        }

        $user = User::find($userId);
        if (!$user) {
            throw new ApiException('User not found for this token', 401);
        }

        DB::table('personal_access_tokens')
            ->where('id', $record->id)
            ->update(['last_used_at' => now()]);

        return [
            'user' => $user,
            'claims' => $claims,
        ];
    }

    public function revokeToken(string $jti): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->where('token', $this->hashJti($jti))
            ->delete();
    }

    private function hashJti(string $jti): string
    {
        return hash('sha256', $jti);
    }
}
