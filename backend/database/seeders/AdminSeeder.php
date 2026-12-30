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

        $phone = (string) env('ADMIN_PHONE', '0900000001');
        $existing = User::where('phone', $phone)->first();

        if ($existing) {
            $existing->update([
                'name' => (string) env('ADMIN_NAME', 'Library Admin'),
                'role' => UserRole::Admin,
                'deposit' => null,
            ]);

            return;
        }

        User::create([
            'name' => (string) env('ADMIN_NAME', 'Library Admin'),
            'phone' => $phone,
            'password' => Hash::make((string) env('ADMIN_PASSWORD', 'password')),
            'role' => UserRole::Admin,
            'deposit' => null,
        ]);
    }
}
