<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * End-to-end coverage for POST /api/v1/email/verify.
 *
 * Drives route → auth:sanctum → throttle → Form Request → Controller → Action →
 * repository → model, against a fresh in-memory SQLite database per test.
 */
final class VerifyEmailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * An unverified user with one usable code already issued. Returns the user
     * and the RAW code (only its hash is stored) so tests can submit it.
     *
     * @return array{0: User, 1: string}
     */
    private function userWithCode(string $code = '123456'): array
    {
        $user = User::factory()->unverified()->create();

        $user->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', $code),
            'expires_at' => now()->addMinutes(15),
        ]);

        return [$user, $code];
    }

    public function test_it_verifies_the_email_with_a_correct_code(): void
    {
        [$user, $code] = $this->userWithCode();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/verify', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email_verified', true);

        // Persisted: the user is verified and the code is now consumed (no row
        // for this user remains unconsumed).
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('email_verification_tokens', [
            'user_id' => $user->id,
            'consumed_at' => null,
        ]);
    }

    public function test_it_rejects_an_incorrect_code(): void
    {
        [$user] = $this->userWithCode('123456');
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/verify', ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Still unverified, and the real code is untouched (not consumed).
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertDatabaseHas('email_verification_tokens', [
            'user_id' => $user->id,
            'consumed_at' => null,
        ]);
    }

    public function test_it_rejects_an_expired_code(): void
    {
        $user = User::factory()->unverified()->create();
        $user->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->subMinute(), // already expired
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/email/verify', ['code' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_it_requires_authentication(): void
    {
        $this->postJson('/api/v1/email/verify', ['code' => '123456'])
            ->assertUnauthorized(); // 401 — no bearer token
    }

    public function test_it_validates_the_code_format(): void
    {
        Sanctum::actingAs(User::factory()->unverified()->create());

        $this->postJson('/api/v1/email/verify', ['code' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_one_users_code_cannot_verify_another_user(): void
    {
        // Alice holds the code; Bob authenticates and submits it. It must fail —
        // the lookup is scoped to the caller's own tokens.
        [$alice, $code] = $this->userWithCode('654321');
        $bob = User::factory()->unverified()->create();
        Sanctum::actingAs($bob);

        $this->postJson('/api/v1/email/verify', ['code' => $code])
            ->assertStatus(422);

        $this->assertNull($bob->fresh()->email_verified_at);
        $this->assertNull($alice->fresh()->email_verified_at);
    }
}
