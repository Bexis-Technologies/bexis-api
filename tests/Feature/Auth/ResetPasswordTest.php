<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Mail\PasswordResetLinkMail;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * End-to-end coverage for POST /api/v1/password/reset.
 *
 * A public endpoint. Most tests insert a token hash directly — the raw token is
 * normally known only from the email — which gives precise control over the
 * token value and its expiry. One test drives the whole forgot → reset flow to
 * prove the real emailed token round-trips.
 */
final class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Store a usable reset token for the user. The caller keeps the raw value to
     * submit; only its hash is persisted, exactly as the Action does.
     */
    private function issueResetToken(User $user, string $rawToken, ?DateTimeInterface $expiresAt = null): void
    {
        $user->passwordResetTokens()->create([
            'token_hash' => hash('sha256', $rawToken),
            'expires_at' => $expiresAt ?? now()->addHour(),
        ]);
    }

    /**
     * A complete, valid reset body. Tests override single keys to exercise one
     * failure at a time.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'ada@technova.test',
            'token' => 'valid-reset-token',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ], $overrides);
    }

    public function test_it_resets_the_password_with_a_valid_token(): void
    {
        $user = User::factory()->create([
            'email' => 'ada@technova.test',
            'password' => 'old-password',
        ]);
        $this->issueResetToken($user, 'valid-reset-token');

        $this->postJson('/api/v1/password/reset', $this->payload())
            ->assertOk()
            ->assertJsonPath('success', true);

        // The new password works and the old one no longer does.
        $user->refresh();
        $this->assertTrue(Hash::check('new-password-123', $user->password));
        $this->assertFalse(Hash::check('old-password', $user->password));
    }

    public function test_the_token_is_single_use(): void
    {
        $user = User::factory()->create(['email' => 'ada@technova.test']);
        $this->issueResetToken($user, 'valid-reset-token');

        $this->postJson('/api/v1/password/reset', $this->payload())->assertOk();

        // The same link again → rejected: the token was consumed by the first reset.
        $this->postJson('/api/v1/password/reset', $this->payload([
            'password' => 'another-password-9',
            'password_confirmation' => 'another-password-9',
        ]))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_it_revokes_existing_api_tokens_on_reset(): void
    {
        $user = User::factory()->create(['email' => 'ada@technova.test']);
        $user->createToken('api'); // an active session/bearer token
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->issueResetToken($user, 'valid-reset-token');

        $this->postJson('/api/v1/password/reset', $this->payload())->assertOk();

        // Every token revoked — a reset logs the user, and any attacker, out.
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_it_rejects_an_unknown_token(): void
    {
        $user = User::factory()->create([
            'email' => 'ada@technova.test',
            'password' => 'old-password',
        ]);
        $this->issueResetToken($user, 'the-real-token');

        $this->postJson('/api/v1/password/reset', $this->payload(['token' => 'a-wrong-token']))
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Password untouched.
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_it_rejects_an_expired_token(): void
    {
        $user = User::factory()->create(['email' => 'ada@technova.test']);
        $this->issueResetToken($user, 'valid-reset-token', now()->subMinute());

        $this->postJson('/api/v1/password/reset', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_a_token_cannot_reset_a_different_users_password(): void
    {
        $alice = User::factory()->create(['email' => 'alice@technova.test']);
        $bob = User::factory()->create([
            'email' => 'bob@technova.test',
            'password' => 'bob-old-password',
        ]);
        $this->issueResetToken($alice, 'alice-token');

        // Bob presents his own email with Alice's token. The lookup is scoped to
        // the user found by email, so Bob has no such token → rejected.
        $this->postJson('/api/v1/password/reset', $this->payload([
            'email' => 'bob@technova.test',
            'token' => 'alice-token',
        ]))->assertStatus(422);

        $this->assertTrue(Hash::check('bob-old-password', $bob->fresh()->password));
    }

    public function test_it_rejects_an_unknown_email(): void
    {
        // Well-formed but unregistered email → the same generic 422 as a bad
        // token (an ApiResponse error envelope), never a field-level hint.
        $this->postJson('/api/v1/password/reset', $this->payload(['email' => 'nobody@technova.test']))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_it_requires_a_confirmed_password(): void
    {
        $this->postJson('/api/v1/password/reset', $this->payload([
            'password_confirmation' => 'does-not-match',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_it_requires_a_minimum_password_length(): void
    {
        $this->postJson('/api/v1/password/reset', $this->payload([
            'password' => 'short',
            'password_confirmation' => 'short',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_a_user_can_reset_their_password_end_to_end(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'ada@technova.test',
            'password' => 'old-password',
        ]);

        // 1) Request a link, then capture the raw token the Action emailed.
        $this->postJson('/api/v1/password/forgot', ['email' => 'ada@technova.test'])->assertOk();

        $rawToken = null;
        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use (&$rawToken): bool {
            $rawToken = $mail->token;

            return $mail->hasTo('ada@technova.test');
        });
        $this->assertNotNull($rawToken);

        // 2) Use that exact token to reset the password.
        $this->postJson('/api/v1/password/reset', [
            'email' => 'ada@technova.test',
            'token' => $rawToken,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('brand-new-password', $user->fresh()->password));
    }
}
