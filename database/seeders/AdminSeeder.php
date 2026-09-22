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

        // Hash directly and write via raw query — no model casts involved
        $hash = Hash::make((string) $password);
        DB::table('users')->where('id', $user->id)->update([
            'password' => $hash,
        ]);

        // Verify immediately
        $stored = DB::table('users')->where('id', $user->id)->value('password');
        if (! Hash::check((string) $password, $stored)) {
            throw new \RuntimeException('Password hash verification failed after write');
        }

        $user->assignRole('super_admin');
    }
}
