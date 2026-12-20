<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * End-to-end coverage for CORE-02 shared authentication, Candidate & Employer
 * registration, role-based redirects, portal separation, account eligibility,
 * logout session invalidation, and /api/v1 Sanctum compatibility.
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
        $this->assertNull($candidate->company_id);
        $this->assertTrue($candidate->isCandidate());
        $this->assertFalse($candidate->isCompanyMember());
        $this->assertDatabaseCount('companies', 0);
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
        $this->assertNull($candidate->company_id);
        $this->assertNull($candidate->email_verified_at);
        $this->assertSame([RoleName::Candidate->value], $candidate->getRoleNames()->all());
        $this->assertFalse($candidate->isSuperAdmin());
        $this->assertFalse($candidate->isCompanyOwner());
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

    public function test_employer_can_register_with_company_and_owner_role_and_is_redirected_to_employer_dashboard(): void
    {
        Mail::fake();

        $this->post('/register/employer', $this->employerPayload())
            ->assertRedirect(route('employer.dashboard'));

        $owner = User::query()->where('email', 'grace@acmehiring.test')->first();

        $this->assertNotNull($owner);
        $this->assertAuthenticatedAs($owner);
        $this->assertNotNull($owner->company_id);
        $this->assertTrue($owner->isCompanyOwner());
        $this->assertTrue($owner->isCompanyMember());
        $this->assertSame([RoleName::CompanyOwner->value], $owner->getRoleNames()->all());

        $this->assertDatabaseHas('companies', [
            'id' => $owner->company_id,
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
        $this->assertNotSame($otherCompany->id, $owner->company_id);
        $this->assertSame([RoleName::CompanyOwner->value], $owner->getRoleNames()->all());
        $this->assertSame('pending', $owner->company->status->value);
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
            User::factory()->owner()->create(['company_id' => $pendingCompany->id]),
            User::factory()->administrator()->create(['company_id' => $activeCompany->id]),
            User::factory()->hrManager()->create(['company_id' => $activeCompany->id]),
            User::factory()->recruiter()->create(['company_id' => $activeCompany->id]),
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

    public function test_login_ignores_cross_portal_intended_urls(): void
    {
        $company = Company::factory()->active()->create();
        $candidate = User::factory()->candidate()->create();
        $employer = User::factory()->owner()->create(['company_id' => $company->id]);

        // Candidate previously attempted to open /employer/dashboard while signed out.
        $this->withSession(['url.intended' => url('/employer/dashboard')])
            ->post('/login', ['email' => $candidate->email, 'password' => 'password'])
            ->assertRedirect(route('candidate.dashboard'));
        $this->post('/logout');

        // Employer previously attempted to open /candidate/dashboard while signed out.
        $this->withSession(['url.intended' => url('/candidate/dashboard')])
            ->post('/login', ['email' => $employer->email, 'password' => 'password'])
            ->assertRedirect(route('employer.dashboard'));
    }

    public function test_login_rejects_inactive_and_unsupported_accounts_without_creating_a_session(): void
    {
        $suspendedCompany = Company::factory()->suspended()->create();
        $rejectedCompany = Company::factory()->rejected()->create();
        $activeCompany = Company::factory()->active()->create();

        $ineligibleUsers = [
            User::factory()->owner()->create(['company_id' => $suspendedCompany->id]),
            User::factory()->owner()->create(['company_id' => $rejectedCompany->id]),
            User::factory()->create(['company_id' => $activeCompany->id]), // roleless
            User::factory()->owner()->create(['company_id' => null]), // orphaned company role
            User::factory()->candidate()->create(['company_id' => $activeCompany->id]), // misconfigured candidate
        ];

        foreach ($ineligibleUsers as $user) {
            $this->from('/login')
                ->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('email');

            $this->assertGuest();
        }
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

    public function test_candidate_and_employer_portals_are_strictly_separated_with_super_admin_bypass(): void
    {
        $activeCompany = Company::factory()->active()->create();
        $suspendedCompany = Company::factory()->suspended()->create();

        $candidate = User::factory()->candidate()->create();
        $owner = User::factory()->owner()->create(['company_id' => $activeCompany->id]);
        $admin = User::factory()->administrator()->create(['company_id' => $activeCompany->id]);
        $hrManager = User::factory()->hrManager()->create(['company_id' => $activeCompany->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $activeCompany->id]);
        $suspendedOwner = User::factory()->owner()->create(['company_id' => $suspendedCompany->id]);
        $superAdmin = User::factory()->superAdmin()->create();

        // Candidate enters Candidate portal, forbidden from Employer portal.
        $this->actingAs($candidate)->get('/candidate/dashboard')->assertOk();
        $this->actingAs($candidate)->get('/employer/dashboard')->assertForbidden();

        // Every company role enters Employer portal, forbidden from Candidate portal.
        foreach ([$owner, $admin, $hrManager, $recruiter] as $companyUser) {
            $this->actingAs($companyUser)->get('/employer/dashboard')->assertOk();
            $this->actingAs($companyUser)->get('/candidate/dashboard')->assertForbidden();
        }

        // Suspended company user cannot enter Employer portal even with an active session.
        $this->actingAs($suspendedOwner)->get('/employer/dashboard')->assertForbidden();

        // SuperAdmin bypasses both portal guards cleanly.
        $this->actingAs($superAdmin)->get('/candidate/dashboard')->assertOk();
        $this->actingAs($superAdmin)->get('/employer/dashboard')->assertOk();
    }

    public function test_employer_dashboard_scopes_company_data_to_authenticated_tenant_only(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);

        $ownerA = User::factory()->owner()->create(['company_id' => $companyA->id]);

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
        $employer = User::factory()->recruiter()->create(['company_id' => $company->id]);

        $this->actingAs($candidate)->get('/login')->assertRedirect(route('candidate.dashboard'));
        $this->actingAs($candidate)->get('/register')->assertRedirect(route('candidate.dashboard'));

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
