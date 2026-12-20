<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Verifies user self-access, Candidate isolation (company_id = null),
 * cross-company isolation, Founder & Administrator governance, self-removal
 * protection, mass-assignment/hidden safeguards, and Super Admin boundaries.
 */
final class UserPolicyAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_assign_role_requires_an_explicit_non_nullable_destination_role(): void
    {
        $method = new ReflectionMethod(UserPolicy::class, 'assignRole');
        $params = $method->getParameters();

        $this->assertCount(3, $params);
        $this->assertSame('newRole', $params[2]->getName());
        $this->assertFalse($params[2]->allowsNull());
        $this->assertFalse($params[2]->isOptional());
    }

    public function test_is_company_member_truth_table_across_all_account_shapes(): void
    {
        $company = Company::factory()->active()->create();

        $this->assertTrue(User::factory()->owner()->create(['company_id' => $company->id])->isCompanyMember());
        $this->assertTrue(User::factory()->administrator()->create(['company_id' => $company->id])->isCompanyMember());
        $this->assertTrue(User::factory()->hrManager()->create(['company_id' => $company->id])->isCompanyMember());
        $this->assertTrue(User::factory()->recruiter()->create(['company_id' => $company->id])->isCompanyMember());

        $this->assertFalse(User::factory()->superAdmin()->create()->isCompanyMember());
        $this->assertFalse(User::factory()->candidate()->create()->isCompanyMember());
        $this->assertFalse(User::factory()->candidate()->create(['company_id' => $company->id])->isCompanyMember());
        $this->assertFalse(User::factory()->create(['company_id' => $company->id])->isCompanyMember());
        $this->assertFalse(User::factory()->owner()->create(['company_id' => null])->isCompanyMember());
        $this->assertFalse(User::factory()->recruiter()->create(['company_id' => null])->isCompanyMember());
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

    public function test_ordinary_profile_mass_assignment_and_serialization_protect_sensitive_fields(): void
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
            'two_factor_secret' => 'injected-secret',
            'two_factor_recovery_codes' => 'injected-codes',
            'roles' => [RoleName::SuperAdmin->value],
            'permissions' => ['company.update'],
        ]);

        $fresh = $candidate->fresh();

        $this->assertSame('Updated Name', $fresh->name);
        $this->assertNull($fresh->company_id);
        $this->assertNull($fresh->email_verified_at);
        $this->assertNull($fresh->oauth_provider);
        $this->assertNull($fresh->oauth_provider_id);
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertSame($originalRoles, $fresh->getRoleNames()->all());
        $this->assertFalse($fresh->isSuperAdmin());

        // Hidden attributes never leak when User is serialized.
        $serialized = $fresh->toArray();
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
        $this->assertArrayNotHasKey('oauth_provider_id', $serialized);
        $this->assertArrayNotHasKey('two_factor_secret', $serialized);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $serialized);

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
        $hrA = User::factory()->hrManager()->create(['company_id' => $companyA->id]);
        $recruiterA = User::factory()->recruiter()->create(['company_id' => $companyA->id]);
        $recruiterB = User::factory()->recruiter()->create(['company_id' => $companyB->id]);

        foreach ([$ownerA, $adminA, $hrA, $recruiterA] as $actor) {
            $this->assertFalse($actor->can('view', $recruiterB));
            $this->assertFalse($actor->can('update', $recruiterB));
            $this->assertFalse($actor->can('assignRole', [$recruiterB, RoleName::HrManager]));
            $this->assertFalse($actor->can('removeMember', $recruiterB));
            $this->assertFalse($actor->can('resetMemberPassword', $recruiterB));
        }
    }

    public function test_super_admin_target_is_protected_from_all_company_roles_and_candidates(): void
    {
        $company = Company::factory()->active()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $actors = [
            User::factory()->owner()->create(['company_id' => $company->id]),
            User::factory()->administrator()->create(['company_id' => $company->id]),
            User::factory()->hrManager()->create(['company_id' => $company->id]),
            User::factory()->recruiter()->create(['company_id' => $company->id]),
            User::factory()->candidate()->create(),
        ];

        foreach ($actors as $actor) {
            $this->assertFalse($actor->can('view', $superAdmin));
            $this->assertFalse($actor->can('update', $superAdmin));
            $this->assertFalse($actor->can('assignRole', [$superAdmin, RoleName::Recruiter]));
            $this->assertFalse($actor->can('removeMember', $superAdmin));
            $this->assertFalse($actor->can('resetMemberPassword', $superAdmin));
        }
    }

    public function test_administrator_cannot_modify_remove_or_reset_founder_or_peer_administrator_or_self(): void
    {
        $company = Company::factory()->active()->create();

        $founder = User::factory()->owner()->create(['company_id' => $company->id]);
        $adminA = User::factory()->administrator()->create(['company_id' => $company->id]);
        $adminB = User::factory()->administrator()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        // Administrator can manage HR Manager / Recruiter colleagues within role ceiling.
        $this->assertTrue($adminA->can('view', $founder));
        $this->assertTrue($adminA->can('view', $adminB));
        $this->assertTrue($adminA->can('view', $recruiter));
        $this->assertTrue($adminA->can('assignRole', [$recruiter, RoleName::HrManager]));
        $this->assertTrue($adminA->can('assignRole', [$recruiter, RoleName::Recruiter]));
        $this->assertTrue($adminA->can('removeMember', $recruiter));
        $this->assertTrue($adminA->can('resetMemberPassword', $recruiter));

        // Founder protection: Administrator cannot modify, remove, or reset Founder.
        $this->assertFalse($adminA->can('update', $founder));
        $this->assertFalse($adminA->can('assignRole', [$founder, RoleName::HrManager]));
        $this->assertFalse($adminA->can('removeMember', $founder));
        $this->assertFalse($adminA->can('resetMemberPassword', $founder));

        // Peer Administrator governance: only Founder may modify, remove, or reset an Administrator.
        $this->assertFalse($adminA->can('assignRole', [$adminB, RoleName::Recruiter]));
        $this->assertFalse($adminA->can('assignRole', [$adminB, RoleName::HrManager]));
        $this->assertFalse($adminA->can('removeMember', $adminB));
        $this->assertFalse($adminA->can('resetMemberPassword', $adminB));

        // Unsafe self-removal and self-demotion are blocked for Administrator.
        $this->assertFalse($adminA->can('removeMember', $adminA));
        $this->assertFalse($adminA->can('assignRole', [$adminA, RoleName::Recruiter]));

        // Privilege ceiling: Administrator cannot promote anyone to Administrator, Founder, SuperAdmin, or Candidate.
        $this->assertFalse($adminA->can('assignRole', [$recruiter, RoleName::Administrator]));
        $this->assertFalse($adminA->can('assignRole', [$recruiter, RoleName::CompanyOwner]));
        $this->assertFalse($adminA->can('assignRole', [$recruiter, RoleName::SuperAdmin]));
        $this->assertFalse($adminA->can('assignRole', [$recruiter, RoleName::Candidate]));
    }

    public function test_founder_can_manage_administrators_and_staff_with_self_removal_and_last_owner_protections(): void
    {
        $company = Company::factory()->active()->create();

        $founder = User::factory()->owner()->create(['company_id' => $company->id]);
        $admin = User::factory()->administrator()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        // Founder can manage Administrators and Recruiters.
        $this->assertTrue($founder->can('assignRole', [$admin, RoleName::HrManager]));
        $this->assertTrue($founder->can('removeMember', $admin));
        $this->assertTrue($founder->can('resetMemberPassword', $admin));
        $this->assertTrue($founder->can('assignRole', [$recruiter, RoleName::Administrator]));
        $this->assertTrue($founder->can('assignRole', [$recruiter, RoleName::CompanyOwner]));
        $this->assertTrue($founder->can('removeMember', $recruiter));
        $this->assertTrue($founder->can('resetMemberPassword', $recruiter));
        $this->assertFalse($founder->can('assignRole', [$recruiter, RoleName::SuperAdmin]));
        $this->assertFalse($founder->can('assignRole', [$recruiter, RoleName::Candidate]));

        // Last Founder cannot be demoted or self-removed.
        $this->assertFalse($founder->can('assignRole', [$founder, RoleName::Administrator]));
        $this->assertFalse($founder->can('removeMember', $founder));

        // With a second Founder, Founder A can demote/remove Founder B, but still cannot self-remove.
        $coFounder = User::factory()->owner()->create(['company_id' => $company->id]);
        $this->assertTrue($founder->can('assignRole', [$coFounder, RoleName::Administrator]));
        $this->assertTrue($founder->can('removeMember', $coFounder));
        $this->assertFalse($founder->can('removeMember', $founder));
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

        // Dashboard dispatch sends SuperAdmin to /admin, and portal pages do not leak candidate or other-tenant records.
        $this->actingAs($superAdmin)
            ->get('/dashboard')
            ->assertRedirect('/admin');

        $this->actingAs($superAdmin)
            ->get('/employer/dashboard')
            ->assertOk()
            ->assertDontSee($candidate->email)
            ->assertDontSee($memberA->email);
    }
}
