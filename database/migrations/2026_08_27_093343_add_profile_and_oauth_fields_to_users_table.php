<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('job_title')->nullable();
            $table->string('avatar_url')->nullable();
            $table->string('oauth_provider')->nullable();
            $table->string('oauth_provider_id')->nullable();

            $table->unique(['oauth_provider', 'oauth_provider_id']);
        });

        // OAuth users never set a password, and the signup form does not collect
        // a person's name. Both are required by the Form Request instead, so the
        // rule can differ per registration path (password vs. Google).
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->change();
            $table->string('password')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['oauth_provider', 'oauth_provider_id']);
            $table->dropColumn(['job_title', 'avatar_url', 'oauth_provider', 'oauth_provider_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
