<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'hello.bexis@gmail.com');
        $password = env('ADMIN_PASSWORD', 'bexis-admin-2026');

        Role::findOrCreate('super_admin', 'web');

        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = User::create([
                'name' => 'Bexis Admin',
                'email' => $email,
                'email_verified_at' => now(),
            ]);
        }

        // Write password hash directly via raw query — avoids all model casts
        DB::table('users')
            ->where('id', $user->id)
            ->update(['password' => Hash::make($password)]);

        $user->assignRole('super_admin');
    }
}
