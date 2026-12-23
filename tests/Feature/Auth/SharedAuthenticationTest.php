<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Company\Actions\RegisterCompanyAction;
use App\Modules\Company\Data\RegisterCompanyData;
use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Events\CompanyRegistered;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Actions\RegisterCandidateAction;
use App\Modules\Identity\Data\RegisterCandidateData;
use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\CandidateProfileRepositoryInterface;
use App\Modules\Identity\Repositories\CompanyMembershipRepositoryInterface;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * End-to-end coverage for CORE-02 shared authentication, Candidate & Employer
 * registration, role-based redirects, portal access (including dual-identity
 * users), account eligibility, logout session invalidation, and /api/v1 Sanctum
 * compatibility under multi-company memberships.
 */
final class SharedAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function employerPayload(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Acme Hiring',
            'name' => 'Grace Hopper',
            'email' => 'grace@acmehiring.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'industry' => 'Technology',
            'size' => '11-50',
            'country' => 'NG',
            'job_title' => 'Founder',
        ], $overrides);
    }

    public function test_guest_can_view_shared_register_page_with_account_type_selection(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('accountType', 'candidate')
                ->has('companySizes', 5)
            );

        $this->get('/register?type=employer')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('accountType', 'employer')
            );

        $this->get('/register?type=invalid')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('accountType', 'candidate')
            );
    }

    public function test_candidate_can_register_without_company_and_is_redirected_to_candidate_dashboard(): void
    {
        $this->post('/register/candidate', [
            'name' => 'Alex Rivera',
            'email' => 'alex@candidate.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('candidate.dashboard'));

        $candidate = User::query()->where('email', 'alex@candidate.test')->first();

        $this->assertNotNull($candidate);
        $this->assertAuthenticatedAs($candidate);
        $this->assertTrue($candidate->hasActiveCandidateProfile());
        $this->assertTrue($candidate->isCandidate());
        $this->assertFalse($candidate->isCompanyMember());
        $this->assertDatabaseHas('candidate_profiles', [
            'user_id' => $candidate->id,
            'status' => CandidateProfileStatus::Active->value,
        ]);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('company_memberships', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_candidate_registration_ignores_privilege_and_tenancy_escalation_fields(): void
    {
        $existingCompany = Company::factory()->active()->create();

        $this->post('/register/candidate', [
            'name' => 'Mallory Candidate',
            'email' => 'mallory@candidate.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => RoleName::SuperAdmin->value,
            'roles' => [RoleName::CompanyOwner->value],
            'company_id' => $existingCompany->id,
            'email_verified_at' => now()->toIso8601String(),
        ])->assertRedirect(route('candidate.dashboard'));

        $candidate = User::query()->where('email', 'mallory@candidate.test')->first();

        $this->assertNotNull($candidate);
        $this->assertNull($candidate->email_verified_at);
        $this->assertTrue($candidate->hasActiveCandidateProfile());
        $this->assertFalse($candidate->hasAnyActiveCompanyMembership());
        $this->assertFalse($candidate->hasActiveMembershipFor($existingCompany));
        $this->assertFalse($candidate->isSuperAdmin());
        $this->assertSame([], $candidate->getRoleNames()->all());
    }

    public function test_candidate_registration_validates_required_fields_and_duplicate_email(): void
    {
        $this->from('/register')
            ->post('/register/candidate', [])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name', 'email', 'password']);

        User::factory()->candidate()->create(['email' => 'taken@candidate.test']);

        $this->from('/register')
            ->post('/register/candidate', [
                'name' => 'Duplicate',
                'email' => 'taken@candidate.test',
                'password' => 'password123',
                'password_confirmation' => 'mismatch',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_employer_can_register_with_company_membership_and_is_redirected_to_employer_dashboard(): void
    {
        Mail::fake();

        $this->post('/register/employer', $this->employerPayload())
            ->assertRedirect(route('employer.dashboard'));

        $owner = User::query()->where('email', 'grace@acmehiring.test')->first();

        $this->assertNotNull($owner);
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue($owner->isCompanyMember());
        $this->assertFalse($owner->hasActiveCandidateProfile());

        $membership = $owner->activeMemberships()->with(['company', 'role'])->first();
        $this->assertNotNull($membership);
        $this->assertTrue($membership->isCompanyOwner());
        $this->assertSame('Founder', $membership->job_title);

        $this->assertDatabaseHas('companies', [
            'id' => $membership->company_id,
            'name' => 'Acme Hiring',
            'slug' => 'acme-hiring',
            'status' => 'pending',
        ]);

        // Web registration uses session auth and does not mint unused API tokens.
        $this->assertDatabaseCount('personal_access_tokens', 0);

        Mail::assertSent(EmailVerificationCodeMail::class, fn (EmailVerificationCodeMail $mail): bool => $mail->hasTo('grace@acmehiring.test'));
    }

    public function test_employer_registration_ignores_privilege_and_status_escalation_fields(): void
    {
        $otherCompany = Company::factory()->active()->create();

        $this->post('/register/employer', $this->employerPayload([
            'role' => RoleName::SuperAdmin->value,
            'status' => 'active',
            'company_id' => $otherCompany->id,
        ]))->assertRedirect(route('employer.dashboard'));

        $owner = User::query()->where('email', 'grace@acmehiring.test')->first();

        $this->assertNotNull($owner);
        $this->assertFalse($owner->isSuperAdmin());
        $this->assertFalse($owner->hasActiveMembershipFor($otherCompany));

        $membership = $owner->activeMemberships()->with(['company', 'role'])->firstOrFail();
        $this->assertNotSame($otherCompany->id, $membership->company_id);
        $this->assertTrue($membership->isCompanyOwner());
        $this->assertSame('pending', $membership->company->status->value);
    }

    public function test_login_redirects_each_role_to_its_designated_portal(): void
    {
        $activeCompany = Company::factory()->active()->create();
        $pendingCompany = Company::factory()->pending()->create();

        $candidate = User::factory()->candidate()->create();
        $this->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect(route('candidate.dashboard'));
        $this->assertAuthenticatedAs($candidate);
        $this->post('/logout');

        $employerRoles = [
            User::factory()->memberOf($pendingCompany, RoleName::CompanyOwner)->create(),
            User::factory()->memberOf($activeCompany, RoleName::Administrator)->create(),
            User::factory()->memberOf($activeCompany, RoleName::HrManager)->create(),
            User::factory()->memberOf($activeCompany, RoleName::Recruiter)->create(),
        ];

        foreach ($employerRoles as $employerUser) {
            $this->post('/login', ['email' => $employerUser->email, 'password' => 'password'])
                ->assertRedirect(route('employer.dashboard'));
            $this->assertAuthenticatedAs($employerUser);
            $this->post('/logout');
        }

        $superAdmin = User::factory()->superAdmin()->create();
        $this->post('/login', ['email' => $superAdmin->email, 'password' => 'password'])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($superAdmin);
    }

    public function test_login_ignores_cross_portal_intended_urls_for_single_portal_users(): void
    {
        $company = Company::factory()->active()->create();
        $candidate = User::factory()->candidate()->create();
        $employer = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        // Candidate-only user previously attempted to open /employer/dashboard while signed out.
        $this->withSession(['url.intended' => url('/employer/dashboard')])
            ->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect(route('candidate.dashboard'));
        $this->post('/logout');

        // Employer-only user previously attempted to open /candidate/dashboard while signed out.
        $this->withSession(['url.intended' => url('/candidate/dashboard')])
            ->post('/login', ['email' => $employer->email, 'password' => 'password'])
            ->assertRedirect(route('employer.dashboard'));
    }

    public function test_login_blocks_external_protocol_relative_malformed_traversal_and_prefix_collision_intended_urls(): void
    {
        $company = Company::factory()->active()->create();
        $candidate = User::factory()->candidate()->create();
        $employer = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $maliciousCandidateUrls = [
            'https://evil.test/candidate/dashboard',
            'http://evil.test/candidate/dashboard',
            '//evil.test/candidate/dashboard',
            'https://localhost@evil.test/candidate/dashboard',
            'javascript:alert(1)',
            '/\\evil.test/candidate/dashboard',
            "/candidate/dashboard\r\nLocation: https://evil.test",
            '/candidate/../employer/dashboard',
            '/candidate/%2e%2e/employer/dashboard',
            '/candidate//dashboard',
            '/candidate-fake',
            '/candidate-public/profile',
            'candidate/dashboard',
        ];

        foreach ($maliciousCandidateUrls as $url) {
            $this->withSession(['url.intended' => $url])
                ->post('/login', ['email' => $candidate->email, 'password' => 'password'])
                ->assertRedirect(route('candidate.dashboard'));
            $this->post('/logout');
        }

        $maliciousEmployerUrls = [
            'https://evil.test/employer/dashboard',
            '//evil.test/employer/dashboard',
            '/employer/../candidate/dashboard',
            '/employer/%2e%2e/candidate/dashboard',
            '/employer//dashboard',
            '/employer-fake',
        ];

        foreach ($maliciousEmployerUrls as $url) {
            $this->withSession(['url.intended' => $url])
                ->post('/login', ['email' => $employer->email, 'password' => 'password'])
                ->assertRedirect(route('employer.dashboard'));
            $this->post('/logout');
        }

        $maliciousSuperAdminUrls = [
            'https://evil.test/admin',
            '//evil.test/admin/waitlist-entries',
            'javascript:alert(1)',
            '/admin/../logout',
            '/admin-fake',
            '/\\evil.test/admin',
        ];

        foreach ($maliciousSuperAdminUrls as $url) {
            $this->withSession(['url.intended' => $url])
                ->post('/login', ['email' => $superAdmin->email, 'password' => 'password'])
                ->assertRedirect('/admin');
            $this->post('/logout');
        }
    }

    public function test_login_honours_valid_same_portal_intended_urls_with_query_strings(): void
    {
        $company = Company::factory()->active()->create();
        $candidate = User::factory()->candidate()->create();
        $employer = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->withSession(['url.intended' => 'http://localhost/candidate/dashboard?tab=profile'])
            ->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect('/candidate/dashboard?tab=profile');
        $this->post('/logout');

        $this->withSession(['url.intended' => '/employer/dashboard?view=jobs&status=draft'])
            ->post('/login', ['email' => $employer->email, 'password' => 'password'])
            ->assertRedirect('/employer/dashboard?view=jobs&status=draft');
        $this->post('/logout');

        $this->withSession(['url.intended' => '/admin/waitlist-entries?tableFilters=1'])
            ->post('/login', ['email' => $superAdmin->email, 'password' => 'password'])
            ->assertRedirect('/admin/waitlist-entries?tableFilters=1');
    }

    public function test_login_rejects_accounts_with_zero_eligible_portals_without_firing_login_event(): void
    {
        Event::fake([Login::class]);

        $suspendedCompany = Company::factory()->suspended()->create();
        $rejectedCompany = Company::factory()->rejected()->create();
        $activeCompany = Company::factory()->active()->create();

        $ineligibleUsers = [
            User::factory()->memberOf($suspendedCompany, RoleName::CompanyOwner)->create(),
            User::factory()->memberOf($rejectedCompany, RoleName::CompanyOwner)->create(),
            User::factory()->memberOf($activeCompany, RoleName::Recruiter, MembershipStatus::Suspended)->create(),
            User::factory()->memberOf($activeCompany, RoleName::Recruiter, MembershipStatus::Removed)->create(),
            User::factory()->candidate(CandidateProfileStatus::Suspended)->create(),
            User::factory()->create(), // no candidate profile and no company memberships
        ];

        foreach ($ineligibleUsers as $user) {
            $this->from('/login')
                ->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('email');

            $this->assertGuest();
        }

        Event::assertNotDispatched(Login::class);

        // Eligible user still fires Login event and preserves remember-me behaviour.
        $eligible = User::factory()->candidate()->create(['remember_token' => null]);
        $this->post('/login', [
            'email' => $eligible->email,
            'password' => 'password',
            'remember' => true,
        ])->assertRedirect(route('candidate.dashboard'));

        Event::assertDispatched(Login::class, fn (Login $event): bool => $event->user->getAuthIdentifier() === $eligible->id && $event->remember === true);
        $this->assertNotNull($eligible->fresh()->remember_token);
    }

    public function test_dual_identity_user_can_login_and_access_both_candidate_and_employer_portals(): void
    {
        $company = Company::factory()->active()->create();
        $dualUser = User::factory()
            ->candidate()
            ->memberOf($company, RoleName::Recruiter)
            ->create();

        // Can sign in cleanly and honour intended URLs in EITHER portal.
        $this->withSession(['url.intended' => '/candidate/dashboard'])
            ->post('/login', ['email' => $dualUser->email, 'password' => 'password'])
            ->assertRedirect('/candidate/dashboard');

        $this->get('/candidate/dashboard')->assertOk();
        $this->get('/employer/dashboard')->assertOk();
    }

    public function test_dashboard_signs_out_authenticated_accounts_that_lose_all_eligible_portals(): void
    {
        $company = Company::factory()->active()->create();
        $owner = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        // Company gets suspended after the user already logged in (no other company or candidate profile).
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();

        // Company gets rejected.
        $company->forceFill(['status' => CompanyStatus::Rejected])->save();

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();

        // Membership gets suspended while company is active.
        $company->forceFill(['status' => CompanyStatus::Active])->save();
        $owner->memberships()->update(['status' => MembershipStatus::Suspended->value]);

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_session_id_is_regenerated_on_login_and_both_registration_flows(): void
    {
        // Login regenerates session ID.
        $candidate = User::factory()->candidate()->create();
        $this->get('/login')->assertOk();
        $beforeLoginId = session()->getId();

        $this->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect(route('candidate.dashboard'));
        $this->assertNotSame($beforeLoginId, session()->getId());
        $this->post('/logout');

        // Candidate registration regenerates session ID.
        $this->get('/register')->assertOk();
        $beforeCandidateRegId = session()->getId();

        $this->post('/register/candidate', [
            'name' => 'Reg Candidate',
            'email' => 'reg-cand@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('candidate.dashboard'));
        $this->assertNotSame($beforeCandidateRegId, session()->getId());
        $this->post('/logout');

        // Employer registration regenerates session ID.
        $this->get('/register?type=employer')->assertOk();
        $beforeEmployerRegId = session()->getId();

        $this->post('/register/employer', $this->employerPayload([
            'email' => 'reg-emp@example.test',
        ]))->assertRedirect(route('employer.dashboard'));
        $this->assertNotSame($beforeEmployerRegId, session()->getId());
    }

    public function test_candidate_registration_enforces_rate_limiting(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->from('/register')->post('/register/candidate', [])->assertRedirect('/register');
        }

        $this->post('/register/candidate', [])->assertStatus(429);
    }

    public function test_employer_registration_enforces_rate_limiting(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->from('/register')->post('/register/employer', [])->assertRedirect('/register');
        }

        $this->post('/register/employer', [])->assertStatus(429);
    }

    public function test_candidate_and_employer_registration_transactions_roll_back_completely_on_failure(): void
    {
        Event::fake([CompanyRegistered::class]);

        // Force failure inside RegisterCandidateAction's transaction.
        $failingProfiles = Mockery::mock(CandidateProfileRepositoryInterface::class);
        $failingProfiles->shouldReceive('createForUser')
            ->once()
            ->andThrow(new RuntimeException('Simulated candidate profile write failure'));

        $this->app->instance(CandidateProfileRepositoryInterface::class, $failingProfiles);

        try {
            app(RegisterCandidateAction::class)->execute(new RegisterCandidateData(
                name: 'Rollback Candidate',
                email: 'rollback-candidate@example.test',
                password: 'password123',
            ));
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException) {
            // Expected rollback trigger.
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('candidate_profiles', 0);

        // Force failure inside RegisterCompanyAction's transaction.
        $failingMemberships = Mockery::mock(CompanyMembershipRepositoryInterface::class);
        $failingMemberships->shouldReceive('create')
            ->once()
            ->andThrow(new RuntimeException('Simulated membership write failure'));

        $this->app->instance(CompanyMembershipRepositoryInterface::class, $failingMemberships);

        try {
            app(RegisterCompanyAction::class)->execute(new RegisterCompanyData(
                companyName: 'Rollback Co',
                name: 'Rollback Owner',
                email: 'rollback-owner@example.test',
                password: 'password123',
                industry: 'Software',
                size: '11-50',
                country: 'NG',
                jobTitle: 'Founder',
            ));
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException) {
            // Expected rollback trigger.
        }

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('company_memberships', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Event::assertNotDispatched(CompanyRegistered::class);
    }

    public function test_email_normalization_prevents_mixed_case_duplicates_and_allows_case_insensitive_login(): void
    {
        // 1. Candidate registration normalizes to lowercase and blocks mixed-case duplicates.
        $this->post('/register/candidate', [
            'name' => 'Case Candidate',
            'email' => '  Case.Candidate@Example.TEST  ',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('candidate.dashboard'));

        $this->assertDatabaseHas('users', ['email' => 'case.candidate@example.test']);
        $this->post('/logout');

        $this->from('/register')
            ->post('/register/candidate', [
                'name' => 'Duplicate Case',
                'email' => 'CASE.CANDIDATE@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        // 2. Employer API registration normalizes email and blocks mixed-case duplicates with exact 422 JSON shape.
        $this->postJson('/api/v1/register', $this->employerPayload([
            'email' => '  Boss.Owner@Acme.TEST  ',
        ]))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'boss.owner@acme.test');

        $duplicateApi = $this->postJson('/api/v1/register', $this->employerPayload([
            'email' => 'BOSS.OWNER@ACME.TEST',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertCount(1, $duplicateApi->json('errors.email'));

        // 3. Employer web registration also rejects mixed-case duplicates against a legacy mixed-case DB row.
        $legacyUser = User::factory()->candidate()->create(['email' => 'Legacy.Mixed@Example.Test']);

        $this->from('/register')
            ->post('/register/employer', $this->employerPayload([
                'email' => 'legacy.mixed@example.test',
            ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        // 4. Case-insensitive login works against both normalized rows and legacy mixed-case DB rows.
        $this->post('/login', [
            'email' => '  CASE.CANDIDATE@EXAMPLE.TEST ',
            'password' => 'password123',
        ])->assertRedirect(route('candidate.dashboard'));
        $this->post('/logout');

        $this->post('/login', [
            'email' => 'legacy.mixed@example.test',
            'password' => 'password',
        ])->assertRedirect(route('candidate.dashboard'));
        $this->assertAuthenticatedAs($legacyUser);
    }

    public function test_login_rate_limits_after_five_failed_attempts(): void
    {
        $candidate = User::factory()->candidate()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')
                ->post('/login', ['email' => $candidate->email, 'password' => 'wrong-password'])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('email');
        }

        // Sixth attempt is throttled even with the real password.
        $this->from('/login')
            ->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_logout_invalidates_session_and_regenerates_csrf_token(): void
    {
        $candidate = User::factory()->candidate()->create();

        $this->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect(route('candidate.dashboard'));

        $oldSessionId = session()->getId();
        $oldCsrfToken = session()->token();

        $this->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertNotSame($oldCsrfToken, session()->token());

        $this->get('/candidate/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_candidate_only_and_employer_only_portals_remain_isolated_with_super_admin_bypass(): void
    {
        $activeCompany = Company::factory()->active()->create();
        $suspendedCompany = Company::factory()->suspended()->create();

        $candidate = User::factory()->candidate()->create();
        $owner = User::factory()->memberOf($activeCompany, RoleName::CompanyOwner)->create();
        $admin = User::factory()->memberOf($activeCompany, RoleName::Administrator)->create();
        $hrManager = User::factory()->memberOf($activeCompany, RoleName::HrManager)->create();
        $recruiter = User::factory()->memberOf($activeCompany, RoleName::Recruiter)->create();
        $suspendedOwner = User::factory()->memberOf($suspendedCompany, RoleName::CompanyOwner)->create();
        $superAdmin = User::factory()->superAdmin()->create();

        // Candidate-only enters Candidate portal, forbidden from Employer portal.
        $this->actingAs($candidate)->get('/candidate/dashboard')->assertOk();
        $this->actingAs($candidate)->get('/employer/dashboard')->assertForbidden();

        // Every company-only role enters Employer portal, forbidden from Candidate portal.
        foreach ([$owner, $admin, $hrManager, $recruiter] as $companyUser) {
            $this->flushSession();
            $this->actingAs($companyUser)->get('/employer/dashboard')->assertOk();
            $this->actingAs($companyUser)->get('/candidate/dashboard')->assertForbidden();
        }

        // Suspended company user cannot enter Employer portal even with an active session.
        $this->flushSession();
        $this->actingAs($suspendedOwner)->get('/employer/dashboard')->assertForbidden();

        // SuperAdmin bypasses both portal guards cleanly.
        $this->flushSession();
        $this->actingAs($superAdmin)->get('/candidate/dashboard')->assertOk();
        $this->actingAs($superAdmin)->get('/employer/dashboard')->assertOk();
    }

    public function test_employer_dashboard_scopes_company_data_to_authenticated_tenant_only(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);

        $ownerA = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();

        $this->actingAs($ownerA)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employer/Dashboard')
                ->where('company.name', 'Alpha Corp')
            )
            ->assertDontSee('Beta Corp');

        $this->assertTrue($ownerA->can('view', $companyA));
        $this->assertFalse($ownerA->can('view', $companyB));
    }

    public function test_authenticated_users_visiting_guest_auth_pages_are_redirected_to_their_portal(): void
    {
        $company = Company::factory()->active()->create();
        $candidate = User::factory()->candidate()->create();
        $employer = User::factory()->memberOf($company, RoleName::Recruiter)->create();

        $this->actingAs($candidate)->get('/login')->assertRedirect(route('candidate.dashboard'));
        $this->actingAs($candidate)->get('/register')->assertRedirect(route('candidate.dashboard'));

        $this->flushSession();
        $this->actingAs($employer)->get('/login')->assertRedirect(route('employer.dashboard'));
        $this->actingAs($employer)->get('/register')->assertRedirect(route('employer.dashboard'));
    }

    public function test_api_v1_register_still_issues_a_working_sanctum_bearer_token(): void
    {
        Mail::fake();

        $registerResponse = $this->postJson('/api/v1/register', $this->employerPayload([
            'email' => 'api-owner@acmehiring.test',
        ]))->assertCreated();

        $token = $registerResponse->json('data.token');
        $this->assertIsString($token);
        $this->assertNotEmpty($token);

        $rawCode = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$rawCode): bool {
            $rawCode = $mail->code;

            return $mail->hasTo('api-owner@acmehiring.test');
        });
        $this->assertNotNull($rawCode);

        // Real Bearer-token round-trip against auth:sanctum endpoint.
        $this->withToken($token)
            ->postJson('/api/v1/email/verify', ['code' => $rawCode])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email_verified', true);
    }
}
