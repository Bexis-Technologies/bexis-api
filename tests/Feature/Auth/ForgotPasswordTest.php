<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Identity\Models\PasswordResetToken;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Mail\PasswordResetLinkMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * End-to-end coverage for POST /api/v1/password/forgot.
 *
 * A public endpoint: drives route → throttle → Form Request → Controller →
 * Action → repositories, against a fresh in-memory SQLite database per test.
 * The defining property tested here is that the endpoint is enumeration-safe —
 * it behaves identically whether or not the email belongs to an account.
 */
final class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_a_reset_link_for_a_registered_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'ada@technova.test']);

        $this->postJson('/api/v1/password/forgot', ['email' => 'ada@technova.test'])
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail): bool {
            return $mail->hasTo('ada@technova.test');
        });

        // Exactly one token hash was stored for the user.
        $this->assertDatabaseHas('password_reset_tokens', ['user_id' => $user->id]);
        $this->assertDatabaseCount('password_reset_tokens', 1);
    }

    public function test_it_does_not_reveal_that_an_email_is_unregistered(): void
    {
        Mail::fake();

        // Same 200 + same success flag as the registered case — nothing sent,
        // nothing stored, no way to tell the address apart from a real one.
        $this->postJson('/api/v1/password/forgot', ['email' => 'nobody@technova.test'])
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_requesting_a_new_link_invalidates_the_previous_one(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'ada@technova.test']);

        $this->postJson('/api/v1/password/forgot', ['email' => 'ada@technova.test'])->assertOk();
        $this->postJson('/api/v1/password/forgot', ['email' => 'ada@technova.test'])->assertOk();

        // Two rows exist, but only the newest is still usable — the first was
        // consumed the moment the second was issued.
        $this->assertDatabaseCount('password_reset_tokens', 2);
        $this->assertSame(1, PasswordResetToken::query()->usable()->count());
    }

    public function test_it_requires_a_well_formed_email(): void
    {
        $this->postJson('/api/v1/password/forgot', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/password/forgot', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_it_rate_limits_after_three_attempts_per_minute(): void
    {
        // throttle:3,1 runs in middleware. Unknown emails still return 200
        // (enumeration-safe), so the first three pass; the fourth is throttled.
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/password/forgot', ['email' => 'ada@technova.test'])
                ->assertOk();
        }

        $this->postJson('/api/v1/password/forgot', ['email' => 'ada@technova.test'])
            ->assertStatus(429);
    }
}
