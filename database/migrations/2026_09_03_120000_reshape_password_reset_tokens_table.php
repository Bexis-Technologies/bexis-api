<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reshapes the framework-default `password_reset_tokens` table (email PK + token
 * + created_at) into the same shape the rest of our token tables use: a per-user
 * row keyed by id, storing only the SHA-256 hash of a high-entropy token, with an
 * explicit expiry and a single-use `consumed_at` marker.
 *
 * The default table was never wired up — we don't use Laravel's Password broker,
 * we drive the whole flow through our own Action + repository — so dropping it
 * loses nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('password_reset_tokens');

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // SHA-256 of a 64-char random token. `unique` is safe here — unlike
            // the 6-digit email OTP, where codes genuinely collide and we had to
            // DROP the unique index, a 256-bit token has far too much entropy to
            // ever repeat.
            $table->string('token_hash', 64)->unique();

            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            // We always look tokens up by user, so index the FK explicitly —
            // Postgres does not auto-index foreign keys.
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');

        // Restore the framework default so a rollback leaves the schema exactly
        // as Laravel shipped it.
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }
};
