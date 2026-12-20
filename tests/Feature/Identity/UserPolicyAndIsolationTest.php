<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies user self-access, Candidate isolation (company_id = null),
 * cross-company isolation, Founder protection, mass-assignment safeguards,
 * and Super Admin boundary behaviour.
 */
final class UserPolicyAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_candidate_accounts_are_strictly_self_scoped_and_isolated(): void
    {
        $company = Company::factory()->active()->create();
        $candidateA = User::factory()->candidate()->create();
        $candidateB = User::factory()->candidate()->create();
        $hrManager = User::factory()->hrManager()->create(['company_id' => $company->id]);

        $this->assertNull($candidateA->company_id);
        $this->assertTrue($candidateA->isCandidate());
        $this->assertFalse($candidateA->isCompanyMember());

        // Self-access is permitted.
        $this->assertTrue($candidateA->can('view', $candidateA));
        $this->assertTrue($candidateA->can('update', $candidateA));

        // Cross-candidate and company access is forbidden.
        $this->assertFalse($candidateA->can('view', $candidateB));
        $this->assertFalse($candidateA->can('update', $candidateB));
        $this->assertFalse($candidateA->can('view', $hrManager));
        $this->assertFalse($candidateA->can('update', $hrManager));
        $this->assertFalse($candidateA->can('assignRole', [$hrManager, RoleName::Recruiter]));
        $this->assertFalse($candidateA->can('removeMember', $hrManager));

        // Company staff cannot arbitrarily access Candidate records via UserPolicy.
        $this->assertFalse($hrManager->can('view', $candidateA));
        $this->assertFalse($hrManager->can('update', $candidateA));
        $this->assertFalse($hrManager->can('removeMember', $candidateA));
    }

    public function test_ordinary_profile_mass_assignment_cannot_modify_security_sensitive_fields(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $candidate = User::factory()->candidate()->unverified()->create();
        $originalRoles = $candidate->getRoleNames()->all();

        $candidate->update([
            'name' => 'Updated Name',
            'company_id' => $companyA->id,
            'email_verified_at' => now(),
            'oauth_provider' => 'google',
            'oauth_provider_id' => 'spoofed-oauth-id',
            'roles' => [RoleName::SuperAdmin->value],
            'permissions' => ['company.update'],
        ]);

        $fresh = $candidate->fresh();

        $this->assertSame('Updated Name', $fresh->name);
        $this->assertNull($fresh->company_id);
        $this->assertNull($fresh->email_verified_at);
        $this->assertNull($fresh->oauth_provider);
        $this->assertNull($fresh->oauth_provider_id);
        $this->assertSame($originalRoles, $fresh->getRoleNames()->all());
        $this->assertFalse($fresh->isSuperAdmin());

        // Same guarantee for a company member attempting to jump tenants.
        $recruiter = User::factory()->recruiter()->create(['company_id' => $companyA->id]);
        $recruiter->update(['company_id' => $companyB->id]);

        $this->assertSame($companyA->id, $recruiter->fresh()->company_id);
    }

    public function test_company_users_are_isolated_from_other_companies_members(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $ownerA = User::factory()->owner()->create(['company_id' => $companyA->id]);
        $adminA = User::factory()->administrator()->create(['company_id' => $companyA->id]);
        $recruiterB = User::factory()->recruiter()->create(['company_id' => $companyB->id]);

        foreach ([$ownerA, $adminA] as $actor) {
            $this->assertFalse($actor->can('view', $recruiterB));
            $this->assertFalse($actor->can('update', $recruiterB));
            $this->assertFalse($actor->can('assignRole', [$recruiterB, RoleName::HrManager]));
            $this->assertFalse($actor->can('removeMember', $recruiterB));
            $this->assertFalse($actor->can('resetMemberPassword', $recruiterB));
        }
    }

    public function test_administrator_can_manage_non_owner_staff_but_cannot_modify_or_remove_founder(): void
    {
        $company = Company::factory()->active()->create();

        $founder = User::factory()->owner()->create(['company_id' => $company->id]);
        $admin = User::factory()->administrator()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        // Administrator can manage non-owner company colleagues within role ceiling.
        $this->assertTrue($admin->can('view', $founder));
        $this->assertTrue($admin->can('view', $recruiter));
        $this->assertTrue($admin->can('assignRole', [$recruiter, RoleName::HrManager]));
        $this->assertTrue($admin->can('assignRole', [$recruiter, RoleName::Recruiter]));
        $this->assertTrue($admin->can('removeMember', $recruiter));
        $this->assertTrue($admin->can('resetMemberPassword', $recruiter));

        // Founder protection: Administrator cannot modify, remove, or reset Founder.
        $this->assertFalse($admin->can('update', $founder));
        $this->assertFalse($admin->can('assignRole', [$founder, RoleName::HrManager]));
        $this->assertFalse($admin->can('removeMember', $founder));
        $this->assertFalse($admin->can('resetMemberPassword', $founder));

        // Privilege ceiling: Administrator cannot promote anyone to Administrator, Founder, SuperAdmin, or Candidate.
        $this->assertFalse($admin->can('assignRole', [$recruiter, RoleName::Administrator]));
        $this->assertFalse($admin->can('assignRole', [$recruiter, RoleName::CompanyOwner]));
        $this->assertFalse($admin->can('assignRole', [$recruiter, RoleName::SuperAdmin]));
        $this->assertFalse($admin->can('assignRole', [$recruiter, RoleName::Candidate]));
    }

    public function test_founder_can_manage_all_company_staff_and_last_owner_cannot_be_removed_or_demoted(): void
    {
        $company = Company::factory()->active()->create();

        $founder = User::factory()->owner()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        $this->assertTrue($founder->can('assignRole', [$recruiter, RoleName::Administrator]));
        $this->assertTrue($founder->can('assignRole', [$recruiter, RoleName::CompanyOwner]));
        $this->assertTrue($founder->can('removeMember', $recruiter));
        $this->assertTrue($founder->can('resetMemberPassword', $recruiter));
        $this->assertFalse($founder->can('assignRole', [$recruiter, RoleName::SuperAdmin]));
        $this->assertFalse($founder->can('assignRole', [$recruiter, RoleName::Candidate]));

        // Last Founder cannot be demoted or removed.
        $this->assertFalse($founder->can('assignRole', [$founder, RoleName::Administrator]));
        $this->assertFalse($founder->can('removeMember', $founder));

        // Once a second Founder exists, removing or demoting a Founder is permitted for a Founder.
        $coFounder = User::factory()->owner()->create(['company_id' => $company->id]);
        $this->assertTrue($founder->can('assignRole', [$coFounder, RoleName::Administrator]));
        $this->assertTrue($founder->can('removeMember', $coFounder));
    }

    public function test_hr_manager_and_recruiter_can_view_colleagues_but_cannot_manage_staff_roles(): void
    {
        $company = Company::factory()->active()->create();

        $hrManager = User::factory()->hrManager()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        $this->assertTrue($hrManager->can('view', $recruiter));
        $this->assertTrue($recruiter->can('view', $hrManager));

        foreach ([$hrManager, $recruiter] as $actor) {
            $target = $actor->is($hrManager) ? $recruiter : $hrManager;
            $this->assertFalse($actor->can('update', $target));
            $this->assertFalse($actor->can('assignRole', [$target, RoleName::Recruiter]));
            $this->assertFalse($actor->can('removeMember', $target));
            $this->assertFalse($actor->can('resetMemberPassword', $target));
        }
    }

    public function test_super_admin_bypass_preserves_explicit_scoping_and_business_invariants(): void
    {
        $companyA = Company::factory()->pending()->create();
        $companyB = Company::factory()->active()->create();

        $superAdmin = User::factory()->superAdmin()->create();
        $memberA = User::factory()->owner()->create(['company_id' => $companyA->id]);
        $candidate = User::factory()->candidate()->create();

        // SuperAdmin bypasses policies via Gate::before even with zero role permissions.
        $this->assertSame([], $superAdmin->getAllPermissions()->pluck('name')->all());
        $this->assertTrue($superAdmin->can('view', $memberA));
        $this->assertTrue($superAdmin->can('view', $candidate));

        // Explicit tenant queries and company lifecycle invariants remain intact under SuperAdmin context.
        $this->actingAs($superAdmin);
        $this->assertFalse($companyA->canOperate());
        $this->assertTrue($companyB->canOperate());
        $this->assertSame([$memberA->id], User::query()->forCompany($companyA)->pluck('id')->all());

        // Dashboard endpoint does not leak candidate or other-tenant records to SuperAdmin.
        $this->actingAs($superAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee($candidate->email)
            ->assertDontSee($memberA->email);
    }
}
