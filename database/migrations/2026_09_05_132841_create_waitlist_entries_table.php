<?php
declare(strict_types=1);

use app\Shared\Enums\WaitlistType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


/**
 * Stores public "join the waitlist" signups — pre-launch marketing capture,
 * unrelated to authenticated users or companies.
 *
 * `email` is unique: a repeat submit is treated as an idempotent success (we
 * return the same 200 and skip a second confirmation email), never a duplicate row.
 */

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('type');                           // WaitlistType: job_seeker | employer
            $table->string('name');     
            $table->string('email')->unique();              // dedupe key
            $table->string('company')->nullable();         // only for employers
            $table->timestamp('confirmation_sent_at')->nullable();  // null until the user clicks the email link
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
