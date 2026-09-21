<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'hello.bexis@gmail.com');
        $password = env('ADMIN_PASSWORD', 'bexis-admin-2026');

        Role::findOrCreate('super_admin', 'web');

        // Delete any existing user with this email to start fresh
        User::where('email', $email)->delete();

        $user = User::create([
            'name' => 'Bexis Admin',
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $user->assignRole('super_admin');
    }
}
