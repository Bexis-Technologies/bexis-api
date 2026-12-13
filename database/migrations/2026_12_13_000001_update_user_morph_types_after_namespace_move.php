<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rewrites morph type columns after User moved from App\Domain to App\Modules.
 *
 * Existing rows (roles, direct permissions, Sanctum tokens) store the fully
 * qualified class name. Without this update they would point at a class that no
 * longer exists: Spatie would silently report no roles and every bearer token
 * would stop resolving. The change is data-only and additive - no table or
 * column is renamed.
 */
return new class extends Migration
{
    private const string LEGACY = 'App\\Domain\\Identity\\Models\\User';

    private const string CURRENT = 'App\\Modules\\Identity\\Models\\User';

    public function up(): void
    {
        $this->rewrite(self::LEGACY, self::CURRENT);
    }

    public function down(): void
    {
        $this->rewrite(self::CURRENT, self::LEGACY);
    }

    private function rewrite(string $from, string $to): void
    {
        $columns = [
            'model_has_roles' => 'model_type',
            'model_has_permissions' => 'model_type',
            'personal_access_tokens' => 'tokenable_type',
        ];

        foreach ($columns as $table => $column) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)->where($column, $from)->update([$column => $to]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
