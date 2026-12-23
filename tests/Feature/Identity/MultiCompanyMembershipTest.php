<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * End-to-end security coverage for CORE-06B:
 * - One person holding different roles across Companies A, B, C AND an
 *   independent CandidateProfile simultaneously.
 * - Zero cross-company permission leakage across policies, middleware, and
 *   Inertia shared props.
 * - Active company context switching (`POST /employer/context`) and proof that
 *   active session context never authorizes access to another company or
 *   stateless `/api/*` routes.
 * - Partial company suspension, membership suspension/removal, and company
 *   deletion preserving the shared User, CandidateProfile, and other memberships.
 */
final class MultiCompanyMembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Route::middleware(['web', 'auth', 'company.permission:'.Permission::CompanySettings->value])
            ->post('/_test/companies/{company}/settings', static fn (Company $company) => response()->json(['company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'company.active', 'company.permission:'.Permission::JobsPublish->value])
            ->post('/api/_test/companies/{company}/publish', static fn (Company $company) => response()->json(['success' => true, 'company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'company.active'])
            ->get('/api/_test/no-explicit-company', static fn () => response()->json(['success' => true]));
    }

    public function test_one_user_can_hold_independent_roles_across_three_companies_and_a_candidate_profile_without_leakage(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);
        $companyC = Company::factory()->active()->create(['name' => 'Gamma Corp']);
        $companyD = Company::factory()->active()->create(['name' => 'Delta Corp']);

        // One person: Admin in A, HR Manager in B, Recruiter in C, plus CandidateProfile; no relation to D.
        $user = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::Administrator, jobTitle: 'Operations Admin')
            ->memberOf($companyB, RoleName::HrManager, jobTitle: 'Head of People')
            ->memberOf($companyC, RoleName::Recruiter, jobTitle: 'External Recruiter')
            ->create();

        // Company A (Administrator): settings/update yes, billing/ownership/jobs.publish no.
        $this->assertTrue($user->can('update', $companyA));
        $this->assertTrue($user->can('manageSettings', $companyA));
        $this->assertTrue($user->can('updateIntelligence', $companyA));
        $this->assertFalse($user->can('manageBilling', $companyA));
        $this->assertFalse($user->hasCompanyPermission($companyA, Permission::JobsPublish));

        // Company B (HR Manager): intelligence + jobs.publish yes, settings/update/billing no.
        $this->assertTrue($user->can('view', $companyB));
        $this->assertTrue($user->can('updateIntelligence', $companyB));
        $this->assertTrue($user->hasCompanyPermission($companyB, Permission::JobsPublish));
        $this->assertFalse($user->can('update', $companyB));
        $this->assertFalse($user->can('manageSettings', $companyB));
        $this->assertFalse($user->can('manageBilling', $companyB));

        // Company C (Recruiter): view + draft jobs yes, intelligence update / publish / settings no.
        $this->assertTrue($user->can('view', $companyC));
        $this->assertTrue($user->hasCompanyPermission($companyC, Permission::JobsCreate));
        $this->assertTrue($user->hasCompanyPermission($companyC, Permission::JobsUpdateDraft));
        $this->assertFalse($user->can('updateIntelligence', $companyC));
        $this->assertFalse($user->can('manageSettings', $companyC));
        $this->assertFalse($user->hasCompanyPermission($companyC, Permission::JobsPublish));

        // Company D (non-member): everything denied.
        $this->assertFalse($user->can('view', $companyD));
        $this->assertFalse($user->hasCompanyPermission($companyD, Permission::CompanyView));

        // Stateless API middleware checks target company independently — zero cross-company bleed.
        Sanctum::actingAs($user);
        $this->postJson("/api/_test/companies/{$companyA->id}/publish")->assertForbidden(); // Admin lacks jobs.publish
        $this->postJson("/api/_test/companies/{$companyB->id}/publish")->assertOk();        // HR Manager has jobs.publish
        $this->postJson("/api/_test/companies/{$companyC->id}/publish")->assertForbidden(); // Recruiter lacks jobs.publish
        $this->postJson("/api/_test/companies/{$companyD->id}/publish")->assertForbidden(); // Non-member
    }

    public function test_active_company_context_switching_scopes_inertia_props_and_never_escalates_other_companies(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);
        $companyC = Company::factory()->suspended()->create(['name' => 'Suspended Corp']);
        $companyD = Company::factory()->active()->create(['name' => 'Stranger Corp']);

        $user = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::Administrator)
            ->memberOf($companyB, RoleName::Recruiter)
            ->memberOf($companyC, RoleName::CompanyOwner)
            ->create();

        // Default employer dashboard selects first eligible company (Alpha Corp — Administrator).
        $this->actingAs($user)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employer/Dashboard')
                ->where('company.id', $companyA->id)
                ->where('company.name', 'Alpha Corp')
                ->where('auth.user.company_id', $companyA->id)
                ->where('auth.user.has_candidate_profile', true)
                ->where('auth.user.roles', [RoleName::Administrator->value])
                ->where('auth.active_context.company_id', $companyA->id)
                ->where('auth.active_context.role', RoleName::Administrator->value)
                ->has('auth.memberships', 2) // Suspended Corp excluded from eligible memberships
                ->where('auth.user.permissions', fn ($perms) => collect($perms)->contains(Permission::CompanySettings->value)
                    && ! collect($perms)->contains(Permission::CandidateProfileView->value))
            );

        // Even while active_company_id is Company A (Administrator), targeting Company B's settings route fails!
        $this->actingAs($user)
            ->post("/_test/companies/{$companyA->id}/settings")
            ->assertOk();

        $this->actingAs($user)
            ->post("/_test/companies/{$companyB->id}/settings")
            ->assertForbidden();

        // Switch active company context to Beta Corp (Recruiter).
        $this->actingAs($user)
            ->post('/employer/context', ['company_id' => $companyB->id])
            ->assertRedirect(route('employer.dashboard'))
            ->assertSessionHas(ActiveCompanyContext::SESSION_KEY, $companyB->id)
            ->assertSessionHas('status');

        // Employer dashboard now reflects Beta Corp (Recruiter) with zero Alpha Corp admin permissions.
        $this->actingAs($user)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employer/Dashboard')
                ->where('company.id', $companyB->id)
                ->where('company.name', 'Beta Corp')
                ->where('auth.user.company_id', $companyB->id)
                ->where('auth.user.roles', [RoleName::Recruiter->value])
                ->where('auth.user.permissions', fn ($perms) => collect($perms)->contains(Permission::JobsCreate->value)
                    && ! collect($perms)->contains(Permission::CompanySettings->value))
            );

        // Visiting Candidate portal exposes ONLY Candidate permissions, never employer permissions.
        $this->actingAs($user)
            ->get('/candidate/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Candidate/Dashboard')
                ->where('auth.user.company_id', null)
                ->where('auth.user.roles', [RoleName::Candidate->value])
                ->where('auth.active_context.portal', 'candidate')
                ->where('auth.user.permissions', fn ($perms) => collect($perms)->contains(Permission::CandidateProfileView->value)
                    && ! collect($perms)->contains(Permission::CompanyView->value))
            );

        // Cannot switch active context to a suspended company or non-member company.
        $this->actingAs($user)
            ->post('/employer/context', ['company_id' => $companyC->id])
            ->assertForbidden();

        $this->actingAs($user)
            ->post('/employer/context', ['company_id' => $companyD->id])
            ->assertForbidden();
    }

    public function test_stateless_api_routes_never_use_web_session_active_company_and_require_explicit_company(): void
    {
        $company = Company::factory()->active()->create();
        $user = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        // Even if web session holds active_company_id, stateless API route without explicit company fails closed.
        Sanctum::actingAs($user);
        $this->withSession([ActiveCompanyContext::SESSION_KEY => $company->id])
            ->getJson('/api/_test/no-explicit-company')
            ->assertForbidden()
            ->assertJsonPath('success', false);

        // Providing explicit X-Company-Id header resolves and validates active membership for that company.
        $this->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $company->id)
            ->getJson('/api/_test/no-explicit-company')
            ->assertOk();

        // Explicit X-Company-Id for another company fails closed.
        $otherCompany = Company::factory()->active()->create();
        $this->withHeader(ActiveCompanyContext::HEADER_NAME, (string) $otherCompany->id)
            ->getJson('/api/_test/no-explicit-company')
            ->assertForbidden();
    }

    public function test_suspending_removing_or_deleting_one_company_preserves_user_candidate_profile_and_other_memberships(): void
    {
        $companyA = Company::factory()->active()->create(['name' => 'Alpha Corp']);
        $companyB = Company::factory()->active()->create(['name' => 'Beta Corp']);

        $user = User::factory()
            ->candidate()
            ->memberOf($companyA, RoleName::CompanyOwner)
            ->memberOf($companyB, RoleName::HrManager)
            ->create();

        // 1) Company A gets suspended while user had Company A selected in session.
        $this->actingAs($user)
            ->withSession([ActiveCompanyContext::SESSION_KEY => $companyA->id])
            ->get('/employer/dashboard')
            ->assertOk();

        $companyA->forceFill(['status' => CompanyStatus::Suspended])->save();

        // User can still log in and access Beta Corp and Candidate portal; stale session falls back to Beta Corp.
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('employer.dashboard'));

        $this->get('/employer/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.id', $companyB->id)
                ->where('company.name', 'Beta Corp')
            );
        $this->get('/candidate/dashboard')->assertOk();

        // 2) Membership in Company B is suspended -> Employer portal blocked, but Candidate portal still works!
        $user->memberships()
            ->where('company_id', $companyB->id)
            ->update(['status' => MembershipStatus::Suspended->value, 'suspended_at' => now()]);

        $this->get('/employer/dashboard')->assertForbidden();
        $this->get('/candidate/dashboard')->assertOk();

        // 3) Deleting Company A cascades ONLY Company A's membership, never the User or CandidateProfile or Company B's row!
        $companyA->delete();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('candidate_profiles', ['user_id' => $user->id, 'status' => 'active']);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $user->id, 'company_id' => $companyA->id]);
        $this->assertDatabaseHas('company_memberships', ['user_id' => $user->id, 'company_id' => $companyB->id]);
    }
}
