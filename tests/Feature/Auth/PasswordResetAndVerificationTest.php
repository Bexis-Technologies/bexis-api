<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Actions\ResetPassword;
use App\Modules\Identity\Actions\VerifyEmailAction;
use App\Modules\Identity\Actions\VerifyEmailByLinkAction;
use App\Modules\Identity\Data\ResetPasswordData;
use App\Modules\Identity\Data\VerifyEmailData;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\EmailVerificationToken;
use App\Modules\Identity\Models\PasswordResetToken;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Modules\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use App\Modules\Notifications\Mail\PasswordResetLinkMail;
use App\Shared\Exceptions\InvalidResetTokenException;
use App\Shared\Exceptions\InvalidVerificationCodeException;
use App\Shared\Http\Middleware\HandleInertiaRequests;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Comprehensive CORE-03 backend coverage for password reset and email
 * verification across Candidate, Employer, Web session, and `/api/v1` flows.
 */
final class PasswordResetAndVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Route::middleware(['web', 'auth', 'verified'])
            ->get('/_test/core03/web-protected', static fn () => response('ok', 200));

        Route::middleware(['api', 'auth:sanctum', 'verified'])
            ->get('/_test/core03/api-protected', static fn () => response()->json(['success' => true]));

        Route::middleware(['api', 'auth:sanctum', 'verified', 'company.active'])
            ->get('/api/_test/core03/companies/{company}/operational', static fn (Company $company) => response()->json(['success' => true]));
    }

    private function createCandidate(array $attributes = [], bool $verified = false): User
    {
        $factory = User::factory()->candidate();
        if (! $verified) {
            $factory = $factory->unverified();
        }

        return $factory->create(array_merge([
            'password' => 'OriginalPass123!',
        ], $attributes));
    }

    private function createEmployer(
        CompanyStatus $status = CompanyStatus::Active,
        array $attributes = [],
        bool $verified = false,
    ): User {
        $company = Company::factory()->create(['status' => $status]);

        $factory = User::factory()->memberOf($company, RoleName::CompanyOwner);
        if (! $verified) {
            $factory = $factory->unverified();
        }

        return $factory->create(array_merge([
            'password' => 'OriginalPass123!',
        ], $attributes));
    }

    // -------------------------------------------------------------------------
    // A. Password Reset
    // -------------------------------------------------------------------------

    public function test_password_reset_link_uses_app_url_not_marketing_frontend_url(): void
    {
        Mail::fake();
        config()->set('app.url', 'https://app.bexis.test');
        config()->set('app.frontend_url', 'https://marketing.bexis.test');

        $candidate = $this->createCandidate(['email' => 'candidate@example.test']);

        $this->postJson('/api/v1/password/forgot', ['email' => '  CANDIDATE@EXAMPLE.TEST  '])
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use ($candidate): bool {
            $url = $mail->resetUrl();
            $rendered = $mail->render();

            return $mail->hasTo($candidate->email)
                && str_starts_with($url, 'https://app.bexis.test/reset-password?token=')
                && str_contains($url, '&email='.urlencode($candidate->email))
                && ! str_contains($url, 'marketing.bexis.test')
                && str_contains($rendered, 'https://app.bexis.test/reset-password?token=');
        });
    }

    public function test_web_forgot_password_is_enumeration_safe_for_existing_and_unknown_emails(): void
    {
        Mail::fake();
        $employer = $this->createEmployer(attributes: ['email' => 'founder@acme.test']);

        $existing = $this->post('/forgot-password', ['email' => $employer->email]);
        $existing->assertRedirect();
        $existing->assertSessionHas('status', 'If an account exists for that email, a password reset link has been sent.');

        Mail::assertSent(PasswordResetLinkMail::class, 1);

        $unknown = $this->post('/forgot-password', ['email' => 'ghost@acme.test']);
        $unknown->assertRedirect();
        $unknown->assertSessionHas('status', 'If an account exists for that email, a password reset link has been sent.');

        Mail::assertSent(PasswordResetLinkMail::class, 1);
    }

    public function test_password_reset_honours_configured_expiry_policy(): void
    {
        Mail::fake();
        config()->set('auth.passwords.users.expire', 10);

        $user = $this->createCandidate(['email' => 'expiry@example.test']);

        $this->postJson('/api/v1/password/forgot', ['email' => $user->email])->assertOk();

        $rawToken = null;
        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use (&$rawToken): bool {
            $rawToken = $mail->token;

            return $mail->expiresInMinutes === 10;
        });

        $this->assertNotNull($rawToken);

        $record = PasswordResetToken::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(10, (int) round(now()->diffInMinutes($record->expires_at)));

        // Advance past the configured 10-minute lifetime → rejected.
        $this->travel(11)->minutes();

        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email,
            'token' => $rawToken,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertTrue(Hash::check('OriginalPass123!', $user->fresh()->password));
    }

    public function test_api_password_reset_endpoint_is_throttled(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/password/reset', [
                'email' => 'nobody@example.test',
                'token' => 'invalid-token',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/password/reset', [
            'email' => 'nobody@example.test',
            'token' => 'invalid-token',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertStatus(429);
    }

    public function test_web_forgot_password_endpoint_is_throttled(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => 'throttle@example.test'])
                ->assertRedirect();
        }

        $this->post('/forgot-password', ['email' => 'throttle@example.test'])
            ->assertStatus(429);
    }

    public function test_web_reset_password_endpoint_is_throttled(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/reset-password', [
                'email' => 'nobody@example.test',
                'token' => 'invalid-token',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/reset-password', [
            'email' => 'nobody@example.test',
            'token' => 'invalid-token',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertStatus(429);
    }

    public function test_successful_password_reset_revokes_sanctum_tokens_invalidates_sessions_and_rotates_remember_token(): void
    {
        Mail::fake();
        Event::fake([PasswordReset::class]);
        config()->set('session.driver', 'database');

        $user = $this->createEmployer(attributes: [
            'email' => 'owner@acme.test',
            'remember_token' => 'old-remember-token-value',
        ], verified: true);
        $otherUser = $this->createCandidate(['email' => 'other@example.test'], verified: true);

        // Issue Sanctum bearer tokens for both users.
        $userBearer = $user->createToken('device-1')->plainTextToken;
        $user->createToken('device-2');
        $otherBearer = $otherUser->createToken('other-device')->plainTextToken;

        // Seed active database web sessions for both users.
        DB::table('sessions')->insert([
            [
                'id' => 'sess-user-1',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'TestBrowser/1',
                'payload' => 'a:0:{}',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'sess-user-2',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'TestBrowser/2',
                'payload' => 'a:0:{}',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'sess-other-1',
                'user_id' => $otherUser->id,
                'ip_address' => '127.0.0.3',
                'user_agent' => 'OtherBrowser/1',
                'payload' => 'a:0:{}',
                'last_activity' => now()->timestamp,
            ],
        ]);

        // Request and capture the reset token.
        $this->postJson('/api/v1/password/forgot', ['email' => 'OWNER@ACME.TEST'])->assertOk();

        $rawToken = null;
        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use (&$rawToken): bool {
            $rawToken = $mail->token;

            return true;
        });

        // Complete the reset with mixed-case email.
        $this->postJson('/api/v1/password/reset', [
            'email' => '  OWNER@ACME.TEST ',
            'token' => (string) $rawToken,
            'password' => 'BrandNewPass456!',
            'password_confirmation' => 'BrandNewPass456!',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();

        // Password changed & remember_token rotated.
        $this->assertTrue(Hash::check('BrandNewPass456!', $user->password));
        $this->assertFalse(Hash::check('OriginalPass123!', $user->password));
        $this->assertNotSame('old-remember-token-value', $user->remember_token);
        $this->assertNotEmpty($user->remember_token);

        // User's Sanctum tokens are revoked; other user's token stays intact.
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $otherUser->tokens()->count());

        // User's persisted web sessions are deleted; other user's session stays intact.
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-user-1']);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-user-2']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-other-1']);

        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $e): bool => $e->user->is($user));

        // Previously issued Sanctum bearer token is now rejected, while other user's still works.
        $this->getJson('/_test/core03/api-protected', [
            'Authorization' => 'Bearer '.$userBearer,
        ])->assertUnauthorized();
        $this->getJson('/_test/core03/api-protected', [
            'Authorization' => 'Bearer '.$otherBearer,
        ])->assertOk();

        // Clear cached Sanctum guard state before testing fresh web login.
        $this->app->make('auth')->forgetGuards();

        // User must authenticate with the new password (old password fails).
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'OriginalPass123!',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'BrandNewPass456!',
        ])->assertRedirect(route('employer.dashboard'));
    }

    public function test_candidate_can_reset_password_via_web_endpoint_and_login_fresh(): void
    {
        Mail::fake();
        $candidate = $this->createCandidate(['email' => 'reset.candidate@example.test']);

        $this->post('/forgot-password', ['email' => $candidate->email])->assertRedirect();

        $rawToken = null;
        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use (&$rawToken): bool {
            $rawToken = $mail->token;

            return true;
        });

        $this->post('/reset-password', [
            'email' => $candidate->email,
            'token' => (string) $rawToken,
            'password' => 'CandidateNewPass9!',
            'password_confirmation' => 'CandidateNewPass9!',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();

        $this->post('/login', [
            'email' => $candidate->email,
            'password' => 'CandidateNewPass9!',
        ])->assertRedirect(route('candidate.dashboard'));
    }

    // -------------------------------------------------------------------------
    // B. Email Verification (Contract, Signed Links, Replay, Throttling)
    // -------------------------------------------------------------------------

    public function test_user_implements_must_verify_email_and_sends_signed_link_and_code(): void
    {
        Mail::fake();
        config()->set('app.url', 'https://app.bexis.test');
        config()->set('app.frontend_url', 'https://marketing.bexis.test');

        $user = $this->createCandidate(['email' => 'contract@example.test']);

        $this->assertInstanceOf(MustVerifyEmail::class, $user);
        $this->assertSame('contract@example.test', $user->getEmailForVerification());
        $this->assertFalse($user->hasVerifiedEmail());

        $user->sendEmailVerificationNotification();

        $verificationUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use ($user, &$verificationUrl): bool {
            $verificationUrl = $mail->verificationUrl;

            return $mail->hasTo($user->email)
                && preg_match('/^\d{6}$/', $mail->code) === 1
                && is_string($mail->verificationUrl)
                && str_starts_with($mail->verificationUrl, 'https://app.bexis.test/email/verify/'.$user->id.'/'.sha1($user->email))
                && ! str_contains($mail->verificationUrl, 'marketing.bexis.test')
                && str_contains($mail->verificationUrl, 'signature=')
                && str_contains($mail->verificationUrl, 'expires=')
                && str_contains($mail->verificationUrl, 'token=')
                && str_contains($mail->render(), $mail->code);
        });

        // Relative signature validates cleanly even when TLS was terminated upstream (e.g. Render proxy).
        $parts = parse_url((string) $verificationUrl);
        $relativeUri = ($parts['path'] ?? '').'?'.($parts['query'] ?? '');

        $this->actingAs($user)
            ->get($relativeUri)
            ->assertRedirect(route('candidate.dashboard'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_signed_verification_link_verifies_candidate_via_web_and_cannot_be_reused(): void
    {
        Mail::fake();
        Event::fake([Verified::class]);

        $candidate = $this->createCandidate(['email' => 'link.candidate@example.test']);
        $candidate->sendEmailVerificationNotification();

        $verificationUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$verificationUrl): bool {
            $verificationUrl = $mail->verificationUrl;

            return true;
        });

        $this->assertNotNull($verificationUrl);

        // First click verifies and redirects to the Candidate dashboard.
        $this->actingAs($candidate)
            ->get($verificationUrl)
            ->assertRedirect(route('candidate.dashboard'))
            ->assertSessionHas('success');

        $this->assertTrue($candidate->fresh()->hasVerifiedEmail());
        $this->assertSame(0, $candidate->emailVerificationTokens()->usable()->count());
        Event::assertDispatched(Verified::class, fn (Verified $e): bool => $e->user->is($candidate));

        // Second click (replay) is rejected — link cannot be reused.
        $this->actingAs($candidate->fresh())
            ->get($verificationUrl)
            ->assertForbidden();
    }

    public function test_signed_verification_link_verifies_employer_via_sanctum_json_and_burns_otp(): void
    {
        Mail::fake();
        $employer = $this->createEmployer(attributes: ['email' => 'link.employer@acme.test']);
        $employer->sendEmailVerificationNotification();

        $verificationUrl = null;
        $code = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$verificationUrl, &$code): bool {
            $verificationUrl = $mail->verificationUrl;
            $code = $mail->code;

            return true;
        });

        Sanctum::actingAs($employer);

        $this->getJson((string) $verificationUrl)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email_verified', true);

        $this->assertTrue($employer->fresh()->hasVerifiedEmail());
        $this->assertSame(0, $employer->emailVerificationTokens()->usable()->count());

        // Replaying the signed link on JSON returns standard ApiResponse 422 envelope.
        $this->getJson((string) $verificationUrl)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_expired_and_tampered_verification_links_are_rejected_on_web_and_json(): void
    {
        Mail::fake();
        $user = $this->createCandidate(['email' => 'tamper@example.test']);
        $user->sendEmailVerificationNotification();

        $verificationUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$verificationUrl): bool {
            $verificationUrl = $mail->verificationUrl;

            return true;
        });

        $tamperedUrl = $verificationUrl.'tampered';

        // Tampered signature on web → 403.
        $this->actingAs($user)
            ->get($tamperedUrl)
            ->assertForbidden();

        // Tampered signature on JSON → standard ApiResponse 403 envelope.
        Sanctum::actingAs($user);
        $this->getJson($tamperedUrl)
            ->assertForbidden()
            ->assertJsonPath('success', false);

        // Travel past the 15-minute expiry → 403.
        $this->travel(16)->minutes();

        $this->getJson((string) $verificationUrl)
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_cannot_verify_a_different_user_or_changed_email(): void
    {
        Mail::fake();
        $alice = $this->createCandidate(['email' => 'alice@example.test']);
        $bob = $this->createCandidate(['email' => 'bob@example.test']);

        $alice->sendEmailVerificationNotification();

        $aliceUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$aliceUrl): bool {
            $aliceUrl = $mail->verificationUrl;

            return true;
        });

        // Bob tries to redeem Alice's signed link → 403; neither account verified.
        $this->actingAs($bob)
            ->get((string) $aliceUrl)
            ->assertForbidden();

        $this->assertFalse($alice->fresh()->hasVerifiedEmail());
        $this->assertFalse($bob->fresh()->hasVerifiedEmail());

        // Alice's email changes after link issuance → hash no longer matches → 403.
        $alice->forceFill(['email' => 'alice.new@example.test'])->save();
        $this->flushSession();

        $this->actingAs($alice->fresh())
            ->get((string) $aliceUrl)
            ->assertForbidden();

        $this->assertFalse($alice->fresh()->hasVerifiedEmail());
    }

    public function test_resending_verification_immediately_invalidates_previous_signed_link(): void
    {
        Mail::fake();
        $user = $this->createCandidate(['email' => 'resend.invalidate@example.test']);

        $user->sendEmailVerificationNotification();
        $firstUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$firstUrl): bool {
            $firstUrl = $mail->verificationUrl;

            return true;
        });

        // Issue a fresh link via the web resend endpoint.
        $this->actingAs($user)
            ->post('/email/verification-notification')
            ->assertRedirect()
            ->assertSessionHas('status');

        $urls = [];
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$urls): bool {
            $urls[] = $mail->verificationUrl;

            return true;
        });
        $secondUrl = end($urls);
        $this->assertNotSame($firstUrl, $secondUrl);

        // Old link is rejected even though its HMAC signature has not expired yet.
        $this->actingAs($user)
            ->get((string) $firstUrl)
            ->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        // Newest link succeeds.
        $this->actingAs($user)
            ->get((string) $secondUrl)
            ->assertRedirect(route('candidate.dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_web_verification_resend_endpoint_is_throttled(): void
    {
        Mail::fake();
        $user = $this->createEmployer(attributes: ['email' => 'resend.throttle@acme.test']);

        $this->actingAs($user)
            ->post('/email/verification-notification')
            ->assertRedirect();

        $this->actingAs($user)
            ->post('/email/verification-notification')
            ->assertStatus(429);
    }

    public function test_unauthenticated_click_on_verification_link_redirects_through_login_and_completes_verification(): void
    {
        Mail::fake();
        $candidate = $this->createCandidate(['email' => 'fresh.browser@example.test']);
        $candidate->sendEmailVerificationNotification();

        $verificationUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$verificationUrl): bool {
            $verificationUrl = $mail->verificationUrl;

            return true;
        });

        // Clicking while logged out redirects to /login and preserves the signed link as intended URL.
        $this->get((string) $verificationUrl)->assertRedirect(route('login'));

        // Logging in redirects back to the intended verification link.
        $loginResponse = $this->post('/login', [
            'email' => $candidate->email,
            'password' => 'OriginalPass123!',
        ]);
        $loginResponse->assertRedirect();

        $redirectTarget = $loginResponse->headers->get('Location');
        $this->assertNotNull($redirectTarget);
        $this->assertStringContainsString('/email/verify/'.$candidate->id.'/'.sha1($candidate->email), $redirectTarget);

        // Following that redirect verifies the email and lands on the Candidate dashboard.
        $this->get($redirectTarget)->assertRedirect(route('candidate.dashboard'));
        $this->assertTrue($candidate->fresh()->hasVerifiedEmail());
    }

    // -------------------------------------------------------------------------
    // C. Candidate & Employer Registration Compatibility
    // -------------------------------------------------------------------------

    public function test_candidate_web_registration_sends_verification_email(): void
    {
        Mail::fake();

        $this->post('/register/candidate', [
            'name' => 'Ada Candidate',
            'email' => 'ada.candidate@example.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ])->assertRedirect(route('candidate.dashboard'));

        $candidate = User::query()->where('email', 'ada.candidate@example.test')->firstOrFail();
        $this->assertFalse($candidate->hasAnyActiveCompanyMembership());
        $this->assertTrue($candidate->isCandidate());
        $this->assertFalse($candidate->hasVerifiedEmail());

        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use ($candidate): bool {
            return $mail->hasTo($candidate->email)
                && is_string($mail->verificationUrl)
                && str_contains($mail->verificationUrl, '/email/verify/'.$candidate->id.'/');
        });
    }

    public function test_candidate_registration_succeeds_even_when_mail_transport_fails(): void
    {
        $this->mock(NotificationSender::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP unreachable'));

        $this->post('/register/candidate', [
            'name' => 'Grace Hopper',
            'email' => 'grace.candidate@example.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ])->assertRedirect(route('candidate.dashboard'));

        $this->assertDatabaseHas('users', ['email' => 'grace.candidate@example.test']);
    }

    public function test_employer_web_and_api_registrations_send_verification_email_and_preserve_contract(): void
    {
        Mail::fake();

        // Web Employer registration
        $this->post('/register/employer', [
            'company_name' => 'Northstar Labs',
            'name' => 'Lina Founder',
            'email' => 'lina@northstar.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'industry' => 'Technology',
            'size' => '11-50',
            'country' => 'NG',
        ])->assertRedirect(route('employer.dashboard'));

        $webFounder = User::query()->where('email', 'lina@northstar.test')->firstOrFail();
        $webMembership = $webFounder->activeMemberships()->first();
        $this->assertNotNull($webMembership);
        $this->assertTrue($webFounder->isCompanyOwnerFor($webMembership->company_id));

        // API v1 Employer registration preserves exact envelope + Sanctum token contract
        $this->postJson('/api/v1/register', [
            'company_name' => 'Apex Systems',
            'name' => 'Tobi Owner',
            'email' => 'tobi@apex.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'industry' => 'Finance',
            'size' => '51-200',
            'country' => 'GB',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'message', 'data' => ['user', 'company', 'token']]);

        $apiFounder = User::query()->where('email', 'tobi@apex.test')->firstOrFail();

        Mail::assertSent(EmailVerificationCodeMail::class, fn (EmailVerificationCodeMail $mail): bool => $mail->hasTo($webFounder->email) && is_string($mail->verificationUrl));
        Mail::assertSent(EmailVerificationCodeMail::class, fn (EmailVerificationCodeMail $mail): bool => $mail->hasTo($apiFounder->email) && is_string($mail->verificationUrl));
    }

    // -------------------------------------------------------------------------
    // D. Verification Enforcement & Non-Blocking Auth / Onboarding Flows
    // -------------------------------------------------------------------------

    public function test_verified_middleware_blocks_unverified_accounts_and_allows_verified_and_super_admin(): void
    {
        $unverifiedCandidate = $this->createCandidate(verified: false);
        $verifiedCandidate = $this->createCandidate(verified: true);
        $unverifiedEmployer = $this->createEmployer(CompanyStatus::Active, verified: false);
        $verifiedActiveEmployer = $this->createEmployer(CompanyStatus::Active, verified: true);
        $verifiedPendingEmployer = $this->createEmployer(CompanyStatus::Pending, verified: true);

        $unverifiedCompanyId = $unverifiedEmployer->activeMemberships()->firstOrFail()->company_id;
        $activeCompanyId = $verifiedActiveEmployer->activeMemberships()->firstOrFail()->company_id;
        $pendingCompanyId = $verifiedPendingEmployer->activeMemberships()->firstOrFail()->company_id;

        $superAdmin = User::factory()->superAdmin()->unverified()->create();

        // Unauthenticated requests are rejected with 401/redirect.
        $this->get('/_test/core03/web-protected')->assertRedirect(route('login'));
        $this->getJson('/_test/core03/api-protected')->assertUnauthorized();

        // Unverified Candidate & Employer are blocked with 403 (never 500).
        $this->actingAs($unverifiedCandidate)->get('/_test/core03/web-protected')->assertForbidden();
        $this->flushSession();
        $this->actingAs($unverifiedEmployer)->get('/_test/core03/web-protected')->assertForbidden();

        Sanctum::actingAs($unverifiedCandidate);
        $this->getJson('/_test/core03/api-protected')
            ->assertForbidden()
            ->assertJsonPath('success', false);

        Sanctum::actingAs($unverifiedEmployer);
        $this->getJson("/api/_test/core03/companies/{$unverifiedCompanyId}/operational")
            ->assertForbidden()
            ->assertJsonPath('success', false);

        // Verified Candidate & Employer are allowed on verified routes.
        $this->app->make('auth')->shouldUse('web');
        $this->flushSession();
        $this->actingAs($verifiedCandidate, 'web')->get('/_test/core03/web-protected')->assertOk();
        $this->flushSession();
        $this->actingAs($verifiedActiveEmployer, 'web')->get('/_test/core03/web-protected')->assertOk();

        Sanctum::actingAs($verifiedCandidate);
        $this->getJson('/_test/core03/api-protected')->assertOk();

        // Composed `verified` + `company.active`: Pending company fails company.active; Active passes both.
        Sanctum::actingAs($verifiedPendingEmployer);
        $this->getJson("/api/_test/core03/companies/{$pendingCompanyId}/operational")->assertForbidden();

        Sanctum::actingAs($verifiedActiveEmployer);
        $this->getJson("/api/_test/core03/companies/{$activeCompanyId}/operational")->assertOk();

        // SuperAdmin bypasses verification gate.
        $this->app->make('auth')->shouldUse('web');
        $this->flushSession();
        $this->actingAs($superAdmin, 'web')->get('/_test/core03/web-protected')->assertOk();
        Sanctum::actingAs($superAdmin);
        $this->getJson("/api/_test/core03/companies/{$pendingCompanyId}/operational")->assertOk();
    }

    public function test_unverified_accounts_can_still_login_access_dashboards_and_logout_while_portal_isolation_holds(): void
    {
        $unverifiedCandidate = $this->createCandidate(['email' => 'unverified.cand@example.test'], verified: false);
        $unverifiedEmployer = $this->createEmployer(CompanyStatus::Pending, ['email' => 'unverified.emp@acme.test'], verified: false);

        // Unverified Candidate can log in, view onboarding/dashboard, cannot cross into Employer portal, and can log out.
        $this->post('/login', [
            'email' => $unverifiedCandidate->email,
            'password' => 'OriginalPass123!',
        ])->assertRedirect(route('candidate.dashboard'));

        $this->get(route('candidate.dashboard'))->assertOk();
        $this->get(route('employer.dashboard'))->assertForbidden();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();

        // Unverified Pending Employer can log in, view Employer dashboard, cannot cross into Candidate portal, and can log out.
        $this->post('/login', [
            'email' => $unverifiedEmployer->email,
            'password' => 'OriginalPass123!',
        ])->assertRedirect(route('employer.dashboard'));

        $this->get(route('employer.dashboard'))->assertOk();
        $this->get(route('candidate.dashboard'))->assertForbidden();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_standard_signed_route_without_token_param_still_enforces_single_use(): void
    {
        $candidate = $this->createCandidate(['email' => 'standard.signed@example.test']);

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(15),
            [
                'id' => $candidate->getKey(),
                'hash' => sha1($candidate->getEmailForVerification()),
            ],
            absolute: false,
        );

        $this->actingAs($candidate)
            ->get($url)
            ->assertRedirect(route('candidate.dashboard'));

        $this->assertTrue($candidate->fresh()->hasVerifiedEmail());

        // Replaying the same URL is rejected.
        $this->actingAs($candidate->fresh())
            ->get($url)
            ->assertForbidden();
    }

    // -------------------------------------------------------------------------
    // E. Blocking-Fix Regression Coverage (Throttles, Sessions, Atomicity, Flash)
    // -------------------------------------------------------------------------

    public function test_failed_verification_attempts_do_not_throttle_verification_resend(): void
    {
        Mail::fake();
        $candidate = $this->createCandidate(['email' => 'recover.resend@example.test']);
        $candidate->sendEmailVerificationNotification();

        $signedUrl = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$signedUrl): bool {
            $signedUrl = $mail->verificationUrl;

            return true;
        });

        // 1) User clicks a tampered/expired verification link (hits `email-verify` bucket).
        $this->actingAs($candidate)
            ->get($signedUrl.'broken')
            ->assertForbidden();

        // 2) User mistypes a 6-digit OTP via API (hits `email-verify` bucket again).
        Sanctum::actingAs($candidate);
        $this->postJson('/api/v1/email/verify', ['code' => '000000'])
            ->assertStatus(422);

        // 3) User can still immediately request a resend via web (`email-resend` bucket is separate).
        $this->app->make('auth')->shouldUse('web');
        $this->actingAs($candidate, 'web')
            ->post('/email/verification-notification')
            ->assertRedirect()
            ->assertSessionHas('status');

        // 4) Subsequent API resend hits the shared `email-resend` bucket and is throttled (1/min).
        Sanctum::actingAs($candidate);
        $this->postJson('/api/v1/email/resend')
            ->assertStatus(429);
    }

    public function test_forgot_and_reset_web_api_twins_share_capability_buckets_without_cross_collision(): void
    {
        // 2 API + 1 web forgot-password requests exhaust the shared 3/min `password-forgot` bucket.
        $this->postJson('/api/v1/password/forgot', ['email' => 'a@example.test'])->assertOk();
        $this->postJson('/api/v1/password/forgot', ['email' => 'b@example.test'])->assertOk();
        $this->post('/forgot-password', ['email' => 'c@example.test'])->assertRedirect();

        // Both web and API forgot endpoints are now throttled.
        $this->postJson('/api/v1/password/forgot', ['email' => 'd@example.test'])->assertStatus(429);
        $this->post('/forgot-password', ['email' => 'e@example.test'])->assertStatus(429);

        // Separate `password-reset` bucket (6/min) is completely unaffected by `password-forgot`.
        $resetPayload = [
            'email' => 'nobody@example.test',
            'token' => 'invalid-token',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ];

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/password/reset', $resetPayload)->assertStatus(422);
            $this->post('/reset-password', $resetPayload)->assertSessionHasErrors('email');
        }

        // 7th attempt across either twin is throttled by the shared `password-reset` bucket.
        $this->postJson('/api/v1/password/reset', $resetPayload)->assertStatus(429);
        $this->post('/reset-password', $resetPayload)->assertStatus(429);
    }

    public function test_authenticate_session_invalidates_active_web_session_after_password_reset_on_non_database_driver(): void
    {
        Mail::fake();
        config()->set('session.driver', 'array');

        $candidate = $this->createCandidate(['email' => 'session.array@example.test'], verified: true);

        // Sign in on web and confirm dashboard works (AuthenticateSession stores password hash).
        $this->post('/login', [
            'email' => $candidate->email,
            'password' => 'OriginalPass123!',
        ])->assertRedirect(route('candidate.dashboard'));

        $this->get(route('candidate.dashboard'))->assertOk();

        // Issue and redeem a password reset through the Action / API flow.
        $this->postJson('/api/v1/password/forgot', ['email' => $candidate->email])->assertOk();

        $rawToken = null;
        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use (&$rawToken): bool {
            $rawToken = $mail->token;

            return true;
        });

        $this->postJson('/api/v1/password/reset', [
            'email' => $candidate->email,
            'token' => (string) $rawToken,
            'password' => 'RotatedPass999!',
            'password_confirmation' => 'RotatedPass999!',
        ])->assertOk();

        // Simulate a fresh PHP-FPM request (clear in-process cached user model on the guard)
        // while keeping the existing session cookie/payload intact.
        $this->app->make('auth')->forgetGuards();

        // Next web request with the old authenticated session must be rejected by AuthenticateSession.
        $this->get(route('candidate.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_reset_skips_sql_session_queries_under_redis_and_file_drivers(): void
    {
        config()->set('session.driver', 'redis');
        config()->set('session.connection', 'nonexistent_redis_connection');

        $user = $this->createCandidate([
            'email' => 'redis.session@example.test',
            'remember_token' => 'old-remember-token',
        ]);
        $user->createToken('api');
        $user->passwordResetTokens()->create([
            'token_hash' => hash('sha256', 'redis-reset-token'),
            'expires_at' => now()->addHour(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->postJson('/api/v1/password/reset', [
            'email' => $user->email,
            'token' => 'redis-reset-token',
            'password' => 'RedisSafePass123!',
            'password_confirmation' => 'RedisSafePass123!',
        ])->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        foreach ($queries as $query) {
            $this->assertStringNotContainsString(
                'sessions',
                strtolower((string) ($query['query'] ?? '')),
                'ResetPassword must not execute session-table SQL when SESSION_DRIVER is not database.',
            );
        }

        $user->refresh();
        $this->assertTrue(Hash::check('RedisSafePass123!', $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_reset_password_atomic_consumption_rejects_simulated_concurrent_replay(): void
    {
        Event::fake([PasswordReset::class]);

        $user = $this->createCandidate(['email' => 'atomic.reset@example.test']);
        $user->passwordResetTokens()->create([
            'token_hash' => hash('sha256', 'atomic-reset-token'),
            'expires_at' => now()->addHour(),
        ]);

        // Simulate a concurrent caller that already claimed the token row (0 affected rows).
        $repo = Mockery::mock(PasswordResetTokenRepositoryInterface::class);
        $repo->shouldReceive('consumeUsableByHashForUser')->once()->andReturn(false);
        $repo->shouldNotReceive('invalidateUsableForUser');

        $action = new ResetPassword(
            users: app(UserRepositoryInterface::class),
            tokens: $repo,
        );

        try {
            $action->execute(new ResetPasswordData(
                email: $user->email,
                token: 'atomic-reset-token',
                password: 'AttackerPassword123!',
            ));
            $this->fail('Expected InvalidResetTokenException when atomic consume returns false.');
        } catch (InvalidResetTokenException) {
            // Expected.
        }

        $this->assertTrue(Hash::check('OriginalPass123!', $user->fresh()->password));
        Event::assertNotDispatched(PasswordReset::class);
    }

    public function test_verify_email_by_link_atomic_consumption_rejects_simulated_concurrent_replay(): void
    {
        Event::fake([Verified::class]);

        $candidate = $this->createCandidate(['email' => 'atomic.link@example.test']);
        /** @var EmailVerificationToken $token */
        $token = $candidate->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->addMinutes(15),
        ]);

        // Simulate a racing request that consumed the token row before our atomic update.
        $repo = Mockery::mock(EmailVerificationTokenRepositoryInterface::class);
        $repo->shouldReceive('consumeUsableByIdForUser')->once()->andReturn(false);
        $repo->shouldNotReceive('invalidateUsableForUser');

        $action = new VerifyEmailByLinkAction($repo);

        try {
            $action->execute(
                user: $candidate,
                id: (string) $candidate->getKey(),
                hash: sha1($candidate->getEmailForVerification()),
                tokenId: (int) $token->getKey(),
            );
            $this->fail('Expected InvalidVerificationCodeException when atomic consume returns false.');
        } catch (InvalidVerificationCodeException) {
            // Expected.
        }

        $this->assertFalse($candidate->fresh()->hasVerifiedEmail());
        Event::assertNotDispatched(Verified::class);
    }

    public function test_verify_email_otp_commits_failed_attempts_and_only_dispatches_verified_once(): void
    {
        Event::fake([Verified::class]);

        $candidate = $this->createCandidate(['email' => 'atomic.otp@example.test']);
        /** @var EmailVerificationToken $token */
        $token = $candidate->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', '654321'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $action = app(VerifyEmailAction::class);

        // Wrong guess inside transaction still persists incremented attempt counter.
        try {
            $action->execute($candidate, new VerifyEmailData(code: '000000'));
            $this->fail('Expected InvalidVerificationCodeException on wrong OTP.');
        } catch (InvalidVerificationCodeException) {
            // Expected.
        }

        $this->assertSame(1, $token->fresh()->attempts);
        $this->assertFalse($candidate->fresh()->hasVerifiedEmail());

        // First valid OTP verifies and dispatches Verified once.
        $action->execute($candidate, new VerifyEmailData(code: '654321'));
        $this->assertTrue($candidate->fresh()->hasVerifiedEmail());
        Event::assertDispatchedTimes(Verified::class, 1);

        // Second submission is idempotent (preserves API contract) and does NOT re-dispatch Verified.
        $action->execute($candidate, new VerifyEmailData(code: '654321'));
        Event::assertDispatchedTimes(Verified::class, 1);

        // Simulated concurrent replay where consumeUsable returns false for another unverified user.
        $racingUser = $this->createCandidate(['email' => 'atomic.otp.race@example.test']);
        /** @var EmailVerificationToken $racingToken */
        $racingToken = $racingUser->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', '777888'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $repo = Mockery::mock(EmailVerificationTokenRepositoryInterface::class);
        $repo->shouldReceive('findCurrentUsableForUser')->once()->andReturn($racingToken);
        $repo->shouldReceive('consumeUsable')->once()->andReturn(false);
        $repo->shouldNotReceive('invalidateUsableForUser');

        $racingAction = new VerifyEmailAction($repo);

        try {
            $racingAction->execute($racingUser, new VerifyEmailData(code: '777888'));
            $this->fail('Expected InvalidVerificationCodeException when atomic consumeUsable returns false.');
        } catch (InvalidVerificationCodeException) {
            // Expected.
        }

        $this->assertFalse($racingUser->fresh()->hasVerifiedEmail());
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_inertia_exposes_status_flash_prop_and_middleware_placement_on_web_post_routes(): void
    {
        Mail::fake();
        $candidate = $this->createCandidate(['email' => 'flash.inertia@example.test']);

        // Confirm HandleInertiaRequests is applied to web POST routes, not to GET verification link.
        $this->assertContains(HandleInertiaRequests::class, Route::getRoutes()->getByName('password.email')->gatherMiddleware());
        $this->assertContains(HandleInertiaRequests::class, Route::getRoutes()->getByName('password.update')->gatherMiddleware());
        $this->assertContains(HandleInertiaRequests::class, Route::getRoutes()->getByName('verification.send')->gatherMiddleware());
        $this->assertNotContains(HandleInertiaRequests::class, Route::getRoutes()->getByName('verification.verify')->gatherMiddleware());

        // Web forgot-password flashes `status` into Inertia shared flash props.
        $this->from(route('login'))
            ->post('/forgot-password', ['email' => $candidate->email])
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('flash.status', 'If an account exists for that email, a password reset link has been sent.')
            );

        // Web verification resend flashes `status` into Inertia shared flash props on dashboard.
        $this->actingAs($candidate)
            ->from(route('candidate.dashboard'))
            ->post('/email/verification-notification')
            ->assertRedirect(route('candidate.dashboard'));

        $this->actingAs($candidate)
            ->get(route('candidate.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Candidate/Dashboard')
                ->where('flash.status', 'A new verification code has been sent to your email.')
            );
    }
}
