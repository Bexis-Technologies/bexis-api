<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verifies the additive morph-type migration rewrites legacy
 * App\Domain\Identity\Models\User rows cleanly and is reversible.
 */
final class UserMorphTypeMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string LEGACY = 'App\\Domain\\Identity\\Models\\User';

    private const string CURRENT = User::class;

    public function test_it_rewrites_legacy_user_morph_types_and_reverses_cleanly(): void
    {
        $user = User::factory()->create();
        $role = Role::findOrCreate(RoleName::CompanyOwner->value, 'web');
        $permission = Permission::findOrCreate('company.update', 'web');

        DB::table('model_has_roles')->insert([
            'role_id' => $role->id,
            'model_type' => self::LEGACY,
            'model_id' => $user->id,
        ]);

        DB::table('model_has_permissions')->insert([
            'permission_id' => $permission->id,
            'model_type' => self::LEGACY,
            'model_id' => $user->id,
        ]);

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => self::LEGACY,
            'tokenable_id' => $user->id,
            'name' => 'api',
            'token' => hash('sha256', 'legacy-token'),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_13_000001_update_user_morph_types_after_namespace_move.php');
        $migration->up();

        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $user->id,
            'model_type' => self::CURRENT,
        ]);
        $this->assertDatabaseHas('model_has_permissions', [
            'model_id' => $user->id,
            'model_type' => self::CURRENT,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => self::CURRENT,
        ]);

        $this->assertTrue($user->fresh()->hasRole(RoleName::CompanyOwner->value));

        $migration->down();

        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $user->id,
            'model_type' => self::LEGACY,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => self::LEGACY,
        ]);
    }
}
