<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class OwnerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('OWNER_EMAIL');
        $password = env('OWNER_PASSWORD');
        $name = env('OWNER_NAME', 'Owner');

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Set OWNER_EMAIL and OWNER_PASSWORD before seeding the owner account.');
        }

        User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'role' => UserRole::Admin,
                'email_verified_at' => now(),
                'privacy_notice_accepted_at' => now(),
                'removed_at' => null,
            ],
        );
    }
}
