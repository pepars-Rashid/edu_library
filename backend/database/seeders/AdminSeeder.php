<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', UserRole::Admin)->exists()) {
            return;
        }

        User::create([
            'name' => env('ADMIN_NAME', 'Library Admin'),
            'phone' => env('ADMIN_PHONE', '0900000001'),
            'password' => Hash::make(env('ADMIN_PASSWORD', 'password')),
            'role' => UserRole::Admin,
        ]);
    }
}
