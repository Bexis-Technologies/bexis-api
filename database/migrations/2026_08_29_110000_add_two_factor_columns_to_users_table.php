<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reserve the two-factor-authentication columns on users.
     *
     * No 2FA behaviour ships yet — these three nullable columns only hold the
     * shape so the users table stays stable once the resource layer, factory
     * and tests start depending on it. The names match Laravel Fortify's own
     * 2FA schema on purpose: it is the de-facto convention, so adopting Fortify
     * (or borrowing its logic) later means the columns already line up.
     *
     *   - two_factor_secret          the TOTP seed behind the authenticator QR
     *   - two_factor_recovery_codes  the one-time backup codes (a JSON array)
     *   - two_factor_confirmed_at    when enrolment completed; null = 2FA off
     *
     * Both secret columns are `text`: once encrypted at rest (via a model cast
     * added with the 2FA feature) the ciphertext runs longer than the
     * plaintext, and the recovery-code array encrypts to a few hundred bytes —
     * more than a default varchar wants to promise.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
            ]);
        });
    }
};
