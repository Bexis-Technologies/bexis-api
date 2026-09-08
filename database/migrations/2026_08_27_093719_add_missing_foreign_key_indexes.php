<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Postgres does not create an index for a foreign key automatically, and
     * `company_id` is filtered on by virtually every tenant-scoped query.
     *
     * (The `role_user` index that used to live here is gone: spatie/laravel-
     * permission owns the role pivot now — `model_has_roles` — and ships its own
     * indexes.)
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('company_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['company_id']);
        });
    }
};
