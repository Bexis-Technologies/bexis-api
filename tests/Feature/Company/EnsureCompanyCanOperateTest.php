<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifies membership-aware company middleware (`company.active`,
 * `company.permission:`, `company.role:`) and platform-level Spatie middleware
 * aliases, including SuperAdmin consistency, explicit API company context,
 * inactive membership rejection, and standard ApiResponse JSON error envelopes.
 */
final class EnsureCompanyCanOperateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Route::middleware(['web', 'company.active'])
            ->get('/_test/company-operational', static fn () => response('ok', 200));

        Route::middleware(['api', 'company.active'])
            ->get('/api/_test/companies/{company}/operational', static fn (Company $company) => response()->json(['success' => true, 'company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'company.active', 'company.permission:'.Permission::JobsPublish->value])
            ->post('/api/_test/companies/{company}/jobs/publish', static fn (Company $company) => response()->json(['success' => true, 'company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'company.role:'.RoleName::CompanyOwner->value])
            ->post('/api/_test/companies/{company}/founder-only', static fn (Company $company) => response()->json(['success' => true, 'company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'company.permission:'.Permission::CompanySettings->value.'|'.Permission::JobsPublish->value])
            ->post('/api/_test/companies/{company}/admin-or-publisher', static fn (Company $company) => response()->json(['success' => true, 'company_id' => $company->id]));

        Route::middleware(['api', 'auth:sanctum', 'role:'.RoleName::SuperAdmin->value])
            ->get('/api/_test/platform-super-admin', static fn () => response()->json(['success' => true]));
    }

    public function test_unauthenticated_requests_preserve_standard_login_redirect_and_401_json(): void
    {
        $company = Company::factory()->active()->create();

        $this->get('/_test/company-operational')
            ->assertRedirect(route('login'));

        $this->getJson("/api/_test/companies/{$company->id}/operational")
            ->assertUnauthorized();
    }

    public function test_active_company_member_passes_operational_guard(): void
    {
        $company = Company::factory()->active()->create();
        $hrManager = User::factory()->memberOf($company, RoleName::HrManager)->create();

        // Without an explicit active_company_id in session, authorization middleware fails closed (no silent fallback).
        $this->actingAs($hrManager)
            ->get('/_test/company-operational')
            ->assertForbidden();

        // With an explicit, verified active_company_id in session, operational access is granted.
        $this->actingAs($hrManager)
            ->withSession([ActiveCompanyContext::SESSION_KEY => $company->id])
            ->get('/_test/company-operational')
            ->assertOk();

        Sanctum::actingAs($hrManager);
        $this->postJson("/api/_test/companies/{$company->id}/jobs/publish")
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_pending_suspended_and_rejected_companies_are_blocked_on_operational_routes(): void
    {
        $statuses = [
            Company::factory()->pending()->create(),
            Company::factory()->suspended()->create(),
            Company::factory()->rejected()->create(),
        ];

        foreach ($statuses as $company) {
            $owner = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

            $this->flushSession();
            $this->actingAs($owner, 'web')
                ->withSession([ActiveCompanyContext::SESSION_KEY => $company->id])
                ->get('/_test/company-operational')
                ->assertForbidden();

            Sanctum::actingAs($owner);
            $this->postJson("/api/_test/companies/{$company->id}/jobs/publish")
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message']);
        }
    }

    public function test_candidate_only_and_inactive_membership_users_are_blocked_on_operational_routes(): void
    {
        $activeCompany = Company::factory()->active()->create();

        $candidate = User::factory()->candidate()->create();
        $suspendedMember = User::factory()->memberOf($activeCompany, RoleName::CompanyOwner, MembershipStatus::Suspended)->create();
        $removedMember = User::factory()->memberOf($activeCompany, RoleName::CompanyOwner, MembershipStatus::Removed)->create();
        $plainUser = User::factory()->create();

        foreach ([$candidate, $suspendedMember, $removedMember, $plainUser] as $user) {
            $this->flushSession();
            $this->actingAs($user, 'web')
                ->get('/_test/company-operational')
                ->assertForbidden();

            Sanctum::actingAs($user);
            $this->getJson("/api/_test/companies/{$activeCompany->id}/operational")
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message']);
        }
    }

    public function test_super_admin_bypasses_company_operational_and_role_permission_middleware_consistently(): void
    {
        $company = Company::factory()->pending()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get('/_test/company-operational')
            ->assertOk();

        Sanctum::actingAs($superAdmin);

        $this->postJson("/api/_test/companies/{$company->id}/jobs/publish")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson("/api/_test/companies/{$company->id}/founder-only")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson("/api/_test/companies/{$company->id}/admin-or-publisher")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/_test/platform-super-admin')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_company_scoped_middleware_enforces_checks_and_returns_standard_api_error_envelope(): void
    {
        $company = Company::factory()->active()->create();
        $founder = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $admin = User::factory()->memberOf($company, RoleName::Administrator)->create();
        $hrManager = User::factory()->memberOf($company, RoleName::HrManager)->create();
        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();
        $candidate = User::factory()->candidate()->create();

        // `company.permission:` — Recruiter lacks `jobs.publish` -> 403 with standard ApiResponse envelope.
        Sanctum::actingAs($recruiter);
        $this->postJson("/api/_test/companies/{$company->id}/jobs/publish")
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);

        // `company.role:` — Founder passes; Recruiter & Candidate receive 403 with standard ApiResponse envelope.
        Sanctum::actingAs($founder);
        $this->postJson("/api/_test/companies/{$company->id}/founder-only")->assertOk();

        foreach ([$recruiter, $candidate] as $user) {
            Sanctum::actingAs($user);
            $this->postJson("/api/_test/companies/{$company->id}/founder-only")
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message']);
        }

        // Pipe-separated `company.permission:` — Administrator (`company.settings`) and HR Manager (`jobs.publish`) pass; Recruiter denied.
        Sanctum::actingAs($admin);
        $this->postJson("/api/_test/companies/{$company->id}/admin-or-publisher")->assertOk();

        Sanctum::actingAs($hrManager);
        $this->postJson("/api/_test/companies/{$company->id}/admin-or-publisher")->assertOk();

        Sanctum::actingAs($recruiter);
        $this->postJson("/api/_test/companies/{$company->id}/admin-or-publisher")
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);

        // Platform `role:super_admin` denies company founders with standard ApiResponse envelope.
        Sanctum::actingAs($founder);
        $this->getJson('/api/_test/platform-super-admin')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);
    }

    public function test_pending_company_retains_access_to_dashboard_onboarding_verification_and_billing_policies(): void
    {
        $pendingCompany = Company::factory()->pending()->create();
        $owner = User::factory()->memberOf($pendingCompany, RoleName::CompanyOwner)->unverified()->create();

        // Dashboard & Employer portal remain accessible for Pending companies.
        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertRedirect(route('employer.dashboard'));

        $this->actingAs($owner)
            ->get('/employer/dashboard')
            ->assertOk();

        // Onboarding, profile, settings, and billing policies remain separate from operational status.
        $this->assertTrue($owner->can('view', $pendingCompany));
        $this->assertTrue($owner->can('update', $pendingCompany));
        $this->assertTrue($owner->can('manageSettings', $pendingCompany));
        $this->assertTrue($owner->can('manageBilling', $pendingCompany));

        // Verification endpoint remains accessible while company is Pending.
        $owner->emailVerificationTokens()->create([
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->addMinutes(15),
        ]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/email/verify', ['code' => '123456'])
            ->assertOk();
    }
}
