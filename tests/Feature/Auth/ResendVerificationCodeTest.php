<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * End-to-end coverage for POST /api/v1/email/resend.
 */
final class ResendVerificationCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resends_a_new_code_and_invalidates_the_old_one(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create();
        $old = $user->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', '111111'),
            'expires_at' => now()->addMinutes(15),
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/resend')
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertSent(EmailVerificationCodeMail::class);

        // The previous code is now consumed, and exactly one usable code remains.
        $this->assertNotNull($old->fresh()->consumed_at);
        $this->assertSame(1, $user->emailVerificationTokens()->usable()->count());
        $this->assertDatabaseCount('email_verification_tokens', 2);
    }

    public function test_it_enforces_a_cooldown_between_resends(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        // First resend is allowed; the second within the same minute is blocked
        // by throttle:1,1 — the 60-second cooldown.
        $this->postJson('/api/v1/email/resend')->assertOk();
        $this->postJson('/api/v1/email/resend')->assertStatus(429);
    }

    public function test_it_rejects_a_resend_when_already_verified(): void
    {
        Mail::fake();

        $user = User::factory()->create(); // verified by default
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/resend')
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Mail::assertNothingSent();
    }

    public function test_it_requires_authentication(): void
    {
        $this->postJson('/api/v1/email/resend')->assertUnauthorized();
    }
}
