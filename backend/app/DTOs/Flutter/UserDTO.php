<?php

namespace App\DTOs\Flutter;

use App\Enums\UserRole;
use App\Models\User;

class UserDTO
{
    public function __construct(
        public int $userId,
        public string $name,
        public string $phone,
        public int $role
    ) {
    }

    public static function fromModel(User $user): self
    {
        $role = $user->role instanceof UserRole ? $user->role->value : (int) $user->role;

        return new self(
            (int) $user->id,
            (string) $user->name,
            (string) $user->phone,
            $role
        );
    }

    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => $this->role,
        ];
    }
}
