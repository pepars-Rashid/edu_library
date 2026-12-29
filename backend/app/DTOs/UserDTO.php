<?php

namespace App\DTOs;

use App\Enums\UserRole;
use App\Models\User;

class UserDTO
{
    public function __construct(
        public int $userId,
        public string $name,
        public string $phone,
        public int $role,
        public ?float $deposit
    ) {}

    public static function fromModel(User $user): self
    {
        $role = $user->role instanceof UserRole ? $user->role->value : (int) $user->role;

        return new self(
            (int) $user->id,
            (string) $user->name,
            (string) $user->phone,
            $role,
            $user->deposit !== null ? (float) $user->deposit : null
        );
    }

    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => $this->role,
            'deposit' => $this->deposit,
        ];
    }
}
