<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the initial Bexis Super Admin from environment configuration.
 *
 * There are deliberately no hardcoded credentials. When ADMIN_EMAIL or
 * ADMIN_PASSWORD is missing the seeder skips with a warning, so a fresh
 * `migrate:fresh --seed` in local/CI still succeeds without creating a
 * predictable account. Existing accounts are never re-passworded; only the
 * role is reconciled.
 */
final class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (blank($email) || blank($password)) {
            $this->command?->warn(
                'Skipping AdminSeeder: set ADMIN_EMAIL and ADMIN_PASSWORD to create the Super Admin.'
            );

            return;
        }

        $user = User::query()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->name = (string) config('admin.name', 'Bexis Admin');
            $user->password = $password;
            $user->email_verified_at = now();
            $user->save();
        }

        if (! $user->hasRole(RoleName::SuperAdmin->value)) {
            $user->assignRole(RoleName::SuperAdmin->value);
        }
    }
}
