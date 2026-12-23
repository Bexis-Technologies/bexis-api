<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Contracts\Recipient;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * End-to-end coverage for POST /api/v1/register.
 *
 * This drives the whole stack over real HTTP — route → throttle → Form Request
 * → Controller → Action → repositories → Resource → ApiResponse — against a
 * fresh in-memory SQLite database per test.
 */
final class RegisterCompanyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // assignRole() throws unless the Spatie role already exists, so the
        // reference-data seeder must run against the fresh database.
        $this->seed(RoleSeeder::class);
    }

    /**
     * A complete, valid request body. Tests override single keys to exercise
     * one failure at a time.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'TechNova',
            'name' => 'Ada Lovelace',
            'email' => 'ada@technova.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'industry' => 'Software',
            'size' => '11-50',
            'country' => 'NG',
            'job_title' => 'Founder',
        ], $overrides);
    }

    public function test_it_registers_a_company_with_an_owner_and_returns_a_token(): void
    {
        $response = $this->postJson('/api/v1/register', $this->validPayload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.company.status', 'pending')
            ->assertJsonPath('data.company.slug', 'technova')
            ->assertJsonPath('data.user.email', 'ada@technova.test')
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.roles', [RoleName::CompanyOwner->value])
            ->assertJsonStructure([
                'success',
                'data' => [
                    'token',
                    'user' => ['id', 'name', 'email', 'roles', 'email_verified'],
                    'company' => ['id', 'name', 'slug', 'status'],
                ],
            ]);

        // A real, non-empty plain-text Sanctum token was issued.
        $this->assertIsString($response->json('data.token'));
        $this->assertNotEmpty($response->json('data.token'));

        // The resource is an allow-list: the password never leaks.
        $this->assertArrayNotHasKey('password', $response->json('data.user'));

        // Persistence: company is pending, owner has an active CompanyOwner
        // membership (no CandidateProfile auto-created), and exactly one API token.
        $companyId = $response->json('data.company.id');

        $this->assertDatabaseHas('companies', [
            'id' => $companyId,
            'name' => 'TechNova',
            'status' => 'pending',
        ]);

        $owner = User::where('email', 'ada@technova.test')->first();
        $this->assertNotNull($owner);
        $this->assertTrue($owner->isCompanyOwnerFor($companyId));
        $this->assertFalse($owner->hasActiveCandidateProfile());
        $this->assertDatabaseHas('company_memberships', [
            'user_id' => $owner->id,
            'company_id' => $companyId,
            'status' => 'active',
        ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_it_sends_a_verification_code_to_the_new_owner(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/register', $this->validPayload())->assertCreated();

        // Registration committed → CompanyRegistered fired → the listener ran →
        // IssueEmailVerificationCode mailed the owner their code.
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail): bool {
            return $mail->hasTo('ada@technova.test');
        });

        // Exactly one code hash was persisted for the owner.
        $owner = User::where('email', 'ada@technova.test')->first();
        $this->assertDatabaseHas('email_verification_tokens', ['user_id' => $owner->id]);
        $this->assertDatabaseCount('email_verification_tokens', 1);
    }

    public function test_it_ignores_privilege_fields_in_the_request_body(): void
    {
        // Privilege-escalation attempt: grant self super_admin, self-activate
        // the company, attach to another tenant. All three must be ignored —
        // the DTO has no such fields and the Action hardcodes role + status.
        $response = $this->postJson('/api/v1/register', $this->validPayload([
            'role' => RoleName::SuperAdmin->value,
            'status' => 'active',
            'company_id' => 999,
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.user.roles', [RoleName::CompanyOwner->value])
            ->assertJsonPath('data.company.status', 'pending');

        $owner = User::where('email', 'ada@technova.test')->first();
        $this->assertNotNull($owner);
        $this->assertFalse($owner->isSuperAdmin());
        $this->assertFalse($owner->hasActiveMembershipFor(999));
        $this->assertTrue($owner->isCompanyOwnerFor($response->json('data.company.id')));
    }

    public function test_it_requires_the_core_fields(): void
    {
        $this->postJson('/api/v1/register', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'company_name', 'name', 'email', 'password', 'industry', 'size', 'country',
            ]);
    }

    public function test_it_rejects_a_company_size_outside_the_enum(): void
    {
        $this->postJson('/api/v1/register', $this->validPayload(['size' => 'gigantic']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('size');
    }

    public function test_it_rejects_a_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@technova.test']);

        $this->postJson('/api/v1/register', $this->validPayload(['email' => 'taken@technova.test']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_it_rejects_a_mismatched_password_confirmation(): void
    {
        $this->postJson('/api/v1/register', $this->validPayload([
            'password_confirmation' => 'does-not-match',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_it_appends_a_numeric_suffix_when_the_slug_collides(): void
    {
        $this->postJson('/api/v1/register', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.company.slug', 'technova');

        // Same company name, different owner email → slug must not collide.
        $this->postJson('/api/v1/register', $this->validPayload([
            'email' => 'second@technova.test',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.company.slug', 'technova-2');
    }

    public function test_it_rate_limits_after_five_attempts_per_minute(): void
    {
        // throttle:5,1 runs in middleware, ahead of validation - so even invalid
        // bodies count against the limit. The sixth request is rejected with 429.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/register', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/register', [])->assertStatus(429);
    }

    public function test_it_still_registers_when_the_verification_email_transport_fails(): void
    {
        // The account is committed before the listener sends the email. A
        // transport outage must not turn a successful registration into a 500;
        // the failure is logged and the resend endpoint stays available.
        Log::spy();

        $this->app->bind(NotificationSender::class, fn (): NotificationSender => new class implements NotificationSender
        {
            public function send(Recipient $recipient, Mailable $mailable): void
            {
                throw new RuntimeException('SMTP transport unavailable');
            }
        });

        $this->postJson('/api/v1/register', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('success', true);

        $owner = User::where('email', 'ada@technova.test')->first();
        $this->assertNotNull($owner);

        // The code was persisted before the send failed, so the user can still
        // verify once mail is restored.
        $this->assertDatabaseHas('email_verification_tokens', ['user_id' => $owner->id]);

        Log::shouldHaveReceived('error')->once();
    }
}
