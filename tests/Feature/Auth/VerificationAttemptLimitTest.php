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
 * Brute-force protection for POST /api/v1/email/verify.
 *
 * A 6-digit code has a small keyspace. Wrong guesses are counted on the
 * current token row and verification is refused past the cap - even for the
 * correct code - until the user requests a new one.
 */
final class VerificationAttemptLimitTest extends TestCase
{
    use RefreshDatabase;

    private const string CODE = '123456';

    /**
     * @return array{0: User, 1: string}
     */
    private function userWithCode(): array
    {
        $user = User::factory()->unverified()->create();

        $user->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', self::CODE),
            'expires_at' => now()->addMinutes(15),
        ]);

        return [$user, self::CODE];
    }

    public function test_it_counts_wrong_guesses_on_the_current_token(): void
    {
        [$user] = $this->userWithCode();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/verify', ['code' => '000000'])->assertStatus(422);

        $this->assertSame(
            1,
            $user->emailVerificationTokens()->whereNull('consumed_at')->value('attempts'),
        );
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_correct_code_after_a_wrong_guess_still_verifies(): void
    {
        [$user, $code] = $this->userWithCode();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/verify', ['code' => '000000'])->assertStatus(422);

        $this->postJson('/api/v1/email/verify', ['code' => $code])->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_it_refuses_further_attempts_once_the_cap_is_reached(): void
    {
        [$user, $code] = $this->userWithCode();
        Sanctum::actingAs($user);

        // Five wrong guesses are allowed: the token records each one and the
        // fifth reaches the cap (attempts = 5).
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/email/verify', ['code' => '000000'])
                ->assertStatus(422);
        }

        $this->assertSame(
            5,
            $user->emailVerificationTokens()->whereNull('consumed_at')->value('attempts'),
        );

        // The sixth request is rejected with 429 even though the code is
        // correct - the token must be reissued before verification can resume.
        $this->postJson('/api/v1/email/verify', ['code' => $code])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many incorrect attempts. Request a new verification code.');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_requesting_a_new_code_resets_the_attempt_counter(): void
    {
        Mail::fake();

        // An exhausted token (the cap has already been reached). Resend is the
        // only HTTP call in this test, so route throttling does not interfere.
        $user = User::factory()->unverified()->create();
        $exhausted = $user->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', self::CODE),
            'expires_at' => now()->addMinutes(15),
            'attempts' => 5,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/resend')->assertOk();

        Mail::assertSent(EmailVerificationCodeMail::class);

        // The exhausted row is consumed and the fresh row starts at zero.
        $this->assertNotNull($exhausted->fresh()->consumed_at);
        $this->assertSame(0, $user->fresh()->emailVerificationTokens()->usable()->value('attempts'));
        $this->assertDatabaseCount('email_verification_tokens', 2);
    }
}
