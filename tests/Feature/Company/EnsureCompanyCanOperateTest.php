<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifies the `company.active` middleware (EnsureCompanyCanOperate) and Spatie
 * middleware aliases (`role:`, `permission:`, `role_or_permission:`), including
 * SuperAdmin consistency, roleless rejection, unauthenticated behaviour, and
 * standard ApiResponse JSON error envelopes.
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
            ->get('/api/_test/company-operational', static fn () => response()->json(['success' => true]));

        Route::middleware(['api', 'auth:sanctum', 'company.active', 'permission:'.Permission::JobsPublish->value])
            ->post('/api/_test/jobs/publish', static fn () => response()->json(['success' => true]));

        Route::middleware(['api', 'auth:sanctum', 'role:'.RoleName::CompanyOwner->value])
            ->post('/api/_test/founder-only', static fn () => response()->json(['success' => true]));

        Route::middleware(['api', 'auth:sanctum', 'role_or_permission:'.RoleName::Administrator->value.'|'.Permission::JobsPublish->value])
            ->post('/api/_test/admin-or-publisher', static fn () => response()->json(['success' => true]));
    }

    public function test_unauthenticated_requests_preserve_standard_login_redirect_and_401_json(): void
    {
        $this->get('/_test/company-operational')
            ->assertRedirect(route('login'));

        $this->getJson('/api/_test/company-operational')
            ->assertUnauthorized();
    }

    public function test_active_company_member_passes_operational_guard(): void
    {
        $company = Company::factory()->active()->create();
        $hrManager = User::factory()->hrManager()->create(['company_id' => $company->id]);

        $this->actingAs($hrManager)
            ->get('/_test/company-operational')
            ->assertOk();

        Sanctum::actingAs($hrManager);
        $this->postJson('/api/_test/jobs/publish')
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
            $owner = User::factory()->owner()->create(['company_id' => $company->id]);

            $this->actingAs($owner)
                ->get('/_test/company-operational')
                ->assertForbidden();

            Sanctum::actingAs($owner);
            $this->postJson('/api/_test/jobs/publish')
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message']);
        }
    }

    public function test_candidate_and_roleless_users_are_blocked_even_with_active_company_id(): void
    {
        $activeCompany = Company::factory()->active()->create();

        $candidate = User::factory()->candidate()->create();
        $misconfiguredCandidate = User::factory()->candidate()->create(['company_id' => $activeCompany->id]);
        $rolelessWithActiveCompany = User::factory()->create(['company_id' => $activeCompany->id]);

        foreach ([$candidate, $misconfiguredCandidate, $rolelessWithActiveCompany] as $user) {
            $this->actingAs($user)
                ->get('/_test/company-operational')
                ->assertForbidden();

            Sanctum::actingAs($user);
            $this->getJson('/api/_test/company-operational')
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message']);
        }
    }

    public function test_super_admin_bypasses_company_operational_and_all_spatie_middleware_consistently(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get('/_test/company-operational')
            ->assertOk();

        Sanctum::actingAs($superAdmin);

        $this->postJson('/api/_test/jobs/publish')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson('/api/_test/founder-only')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson('/api/_test/admin-or-publisher')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_spatie_middleware_enforces_checks_and_returns_standard_api_error_envelope(): void
    {
        $company = Company::factory()->active()->create();
        $founder = User::factory()->owner()->create(['company_id' => $company->id]);
        $admin = User::factory()->administrator()->create(['company_id' => $company->id]);
        $hrManager = User::factory()->hrManager()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);
        $candidate = User::factory()->candidate()->create();

        // `permission:` — Recruiter lacks `jobs.publish` -> 403 with standard ApiResponse envelope.
        Sanctum::actingAs($recruiter);
        $this->postJson('/api/_test/jobs/publish')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);

        // `role:` — Founder passes; Recruiter & Candidate receive 403 with standard ApiResponse envelope.
        Sanctum::actingAs($founder);
        $this->postJson('/api/_test/founder-only')->assertOk();

        foreach ([$recruiter, $candidate] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/_test/founder-only')
                ->assertForbidden()
                ->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message']);
        }

        // `role_or_permission:` — Administrator (by role) and HR Manager (by permission) pass; Recruiter denied.
        Sanctum::actingAs($admin);
        $this->postJson('/api/_test/admin-or-publisher')->assertOk();

        Sanctum::actingAs($hrManager);
        $this->postJson('/api/_test/admin-or-publisher')->assertOk();

        Sanctum::actingAs($recruiter);
        $this->postJson('/api/_test/admin-or-publisher')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);
    }

    public function test_pending_company_retains_access_to_dashboard_onboarding_verification_and_billing_policies(): void
    {
        $pendingCompany = Company::factory()->pending()->create();
        $owner = User::factory()->owner()->unverified()->create(['company_id' => $pendingCompany->id]);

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
