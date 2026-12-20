<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifies the `company.active` middleware (EnsureCompanyCanOperate) and Spatie
 * middleware aliases, confirming operational recruitment checks stay separate
 * from onboarding, verification, dashboard, and account-management flows.
 */
final class EnsureCompanyCanOperateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Route::middleware(['web', 'auth', 'company.active'])
            ->get('/_test/company-operational', static fn () => response('ok', 200));

        Route::middleware(['api', 'auth:sanctum', 'company.active', 'permission:'.Permission::JobsPublish->value])
            ->post('/api/_test/jobs/publish', static fn () => response()->json(['success' => true]));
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
                ->assertJsonPath('success', false);
        }
    }

    public function test_candidate_is_blocked_on_company_operational_routes(): void
    {
        $candidate = User::factory()->candidate()->create();

        $this->actingAs($candidate)
            ->get('/_test/company-operational')
            ->assertForbidden();

        Sanctum::actingAs($candidate);
        $this->postJson('/api/_test/jobs/publish')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_super_admin_bypasses_company_operational_guard(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get('/_test/company-operational')
            ->assertOk();
    }

    public function test_permission_middleware_alias_enforces_role_permissions(): void
    {
        $company = Company::factory()->active()->create();
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        // Recruiter belongs to an Active company but lacks `jobs.publish`.
        Sanctum::actingAs($recruiter);
        $this->postJson('/api/_test/jobs/publish')
            ->assertForbidden();
    }

    public function test_pending_company_retains_access_to_dashboard_onboarding_verification_and_billing_policies(): void
    {
        $pendingCompany = Company::factory()->pending()->create();
        $owner = User::factory()->owner()->unverified()->create(['company_id' => $pendingCompany->id]);

        // Dashboard remains accessible for Pending companies.
        $this->actingAs($owner)
            ->get('/dashboard')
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
