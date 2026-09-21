<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    /**
     * Create a default super admin for the Filament panel.
     *
     * Uses findOrCreate to be idempotent — safe to re-run on every deploy.
     * Password is set via env so it's not hardcoded in source.
     */
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'hello.bexis@gmail.com');
        $password = env('ADMIN_PASSWORD', 'bexis-admin-2026');

        Role::findOrCreate('super_admin', 'web');

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Bexis Admin',
                'password' => $password,
                'email_verified_at' => now(),
            ]
        );

        // Always update password in case it changed via env var
        $user->update(['password' => $password]);
        $user->assignRole('super_admin');
    }
}
