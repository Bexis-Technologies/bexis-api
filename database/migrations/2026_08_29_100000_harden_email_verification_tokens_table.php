<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reshape email_verification_tokens for the short-code design.
     *
     * Both changes follow from swapping a long magic-link token for a 6-digit
     * numeric code the user types back in:
     *
     *   1. Drop the UNIQUE index on token_hash. A 6-digit code has only a
     *      million possible values, so once a handful are live at once two
     *      users will eventually be issued the same code — identical raw code,
     *      identical SHA-256 hash. A unique constraint would turn that ordinary
     *      collision into a failed INSERT during registration. Dropping it is
     *      safe because we never look a code up by its hash alone: verification
     *      is authenticated, so we find the row by user_id (still indexed) and
     *      only then compare the hash.
     *
     *   2. Add `attempts`. A short code is brute-forceable, so the row counts
     *      wrong guesses and the endpoint refuses further tries past a cap.
     *      tinyint (0-255) dwarfs the cap of 5. It sits on the token row, not
     *      the user, so issuing a fresh code starts the count over at zero.
     */
    public function up(): void
    {
        Schema::table('email_verification_tokens', function (Blueprint $table) {
            $table->dropUnique(['token_hash']);
            $table->unsignedTinyInteger('attempts')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('email_verification_tokens', function (Blueprint $table) {
            $table->dropColumn('attempts');
            $table->unique('token_hash');
        });
    }
};
