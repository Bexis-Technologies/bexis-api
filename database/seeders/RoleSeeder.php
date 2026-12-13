<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Enums\Permission as PermissionEnum;
use App\Modules\Identity\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Roles and permissions are reference data: a fixed, platform-wide list
     * rather than per-company configuration.
     *
     * Everything is driven off the RoleName and Permission enums, so the enums
     * stay the single source of truth — the database can never drift from the
     * policy declared in code. Adding a case, or moving a permission between
     * roles in RoleName::permissions(), and re-running is all it takes.
     *
     * findOrCreate + syncPermissions make this idempotent: a re-run reconciles
     * each role's permission set to exactly what the enum declares, adding and
     * removing as needed.
     *
     * The guard is 'web' — the only guard mapped to the User model (see
     * config/auth.php), which is also the guard a Sanctum-authenticated user
     * resolves to when their permissions are checked.
     */
    public function run(): void
    {
        // Spatie caches the compiled permission map. Wipe it up front so this
        // re-seed is reflected immediately instead of serving a stale cache.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionEnum::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (RoleName::cases() as $roleName) {
            $role = Role::findOrCreate($roleName->value, 'web');

            $role->syncPermissions(
                array_map(
                    fn (PermissionEnum $permission) => $permission->value,
                    $roleName->permissions()
                )
            );
        }
    }
}
