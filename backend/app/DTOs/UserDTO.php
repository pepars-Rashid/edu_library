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
        public string $roleName,
        public ?float $deposit
    ) {}

    public static function fromModel(User $user): self
    {
        $role = $user->role instanceof UserRole ? $user->role : UserRole::from((int) $user->role);

        return new self(
            (int) $user->id,
            (string) $user->name,
            (string) $user->phone,
            $role->value,
            strtolower($role->name),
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
            'role_name' => $this->roleName,
            'deposit' => $this->deposit,
        ];
    }
}
