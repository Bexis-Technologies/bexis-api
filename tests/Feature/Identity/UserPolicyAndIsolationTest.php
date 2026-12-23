<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\CompanyMembershipPolicy;
use App\Modules\Identity\Policies\UserPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Verifies self-scoped UserPolicy, independent CandidateProfilePolicy privacy,
 * membership-scoped CompanyMembershipPolicy (Founder & Administrator
 * governance, self-removal & last-owner protections), removal of company-admin
 * global password reset, mass-assignment/hidden safeguards, and SuperAdmin boundaries.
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
        $method = new ReflectionMethod(CompanyMembershipPolicy::class, 'assignRole');
        $params = $method->getParameters();

        $this->assertCount(3, $params);
        $this->assertSame('newRole', $params[2]->getName());
        $this->assertFalse($params[2]->allowsNull());
        $this->assertFalse($params[2]->isOptional());

        // Company-admin global password reset capability is completely removed from UserPolicy.
        $this->assertFalse(method_exists(UserPolicy::class, 'resetMemberPassword'));
        $this->assertFalse(method_exists(UserPolicy::class, 'assignRole'));
        $this->assertFalse(method_exists(UserPolicy::class, 'removeMember'));
    }

    public function test_is_company_member_truth_table_across_all_account_shapes(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $owner = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $admin = User::factory()->memberOf($companyA, RoleName::Administrator)->create();
        $hrManager = User::factory()->memberOf($companyA, RoleName::HrManager)->create();
        $recruiter = User::factory()->memberOf($companyA, RoleName::Recruiter)->create();
        $dualIdentity = User::factory()->candidate()->memberOf($companyA, RoleName::HrManager)->create();

        $this->assertTrue($owner->isCompanyMember());
        $this->assertTrue($owner->isCompanyMember($companyA));
        $this->assertFalse($owner->isCompanyMember($companyB));
        $this->assertTrue($admin->isCompanyMember($companyA));
        $this->assertTrue($hrManager->isCompanyMember($companyA));
        $this->assertTrue($recruiter->isCompanyMember($companyA));

        // Dual-identity user is BOTH a Candidate and a company member in Company A (not Company B).
        $this->assertTrue($dualIdentity->isCandidate());
        $this->assertTrue($dualIdentity->isCompanyMember($companyA));
        $this->assertFalse($dualIdentity->isCompanyMember($companyB));

        $this->assertFalse(User::factory()->superAdmin()->create()->isCompanyMember());
        $this->assertFalse(User::factory()->candidate()->create()->isCompanyMember());
        $this->assertFalse(User::factory()->create()->isCompanyMember());
        $this->assertFalse(User::factory()->memberOf($companyA, RoleName::Recruiter, MembershipStatus::Suspended)->create()->isCompanyMember($companyA));
        $this->assertFalse(User::factory()->memberOf($companyA, RoleName::Recruiter, MembershipStatus::Removed)->create()->isCompanyMember($companyA));
    }

    public function test_user_and_candidate_profile_records_are_strictly_self_scoped_and_private_from_employers(): void
    {
        $company = Company::factory()->active()->create();
        $candidateA = User::factory()->candidate()->create();
        $candidateB = User::factory()->candidate()->create();

        // Dual-identity employee who works at $company AND maintains a private CandidateProfile.
        $dualEmployee = User::factory()->candidate()->memberOf($company, RoleName::Recruiter)->create();
        $founder = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $hrManager = User::factory()->memberOf($company, RoleName::HrManager)->create();

        /** @var CandidateProfile $dualProfile */
        $dualProfile = $dualEmployee->candidateProfile;
        /** @var CandidateProfile $candidateAProfile */
        $candidateAProfile = $candidateA->candidateProfile;

        // Self-access is permitted on own User and own CandidateProfile.
        $this->assertTrue($candidateA->can('view', $candidateA));
        $this->assertTrue($candidateA->can('update', $candidateA));
        $this->assertTrue($candidateA->can('view', $candidateAProfile));
        $this->assertTrue($candidateA->can('update', $candidateAProfile));
        $this->assertTrue($dualEmployee->can('view', $dualProfile));
        $this->assertTrue($dualEmployee->can('update', $dualProfile));

        // Cross-candidate access is forbidden.
        $this->assertFalse($candidateA->can('view', $candidateB));
        $this->assertFalse($candidateA->can('update', $candidateB));
        $this->assertFalse($candidateB->can('view', $candidateAProfile));

        // Employer Founder and HR Manager CANNOT access an employee's private CandidateProfile or User identity.
        foreach ([$founder, $hrManager] as $employer) {
            $this->assertFalse($employer->can('view', $dualProfile));
            $this->assertFalse($employer->can('update', $dualProfile));
            $this->assertFalse($employer->can('view', $candidateAProfile));
            $this->assertFalse($employer->can('view', $dualEmployee));
            $this->assertFalse($employer->can('update', $dualEmployee));
        }
    }

    public function test_ordinary_profile_and_membership_mass_assignment_protect_sensitive_fields(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $candidate = User::factory()->candidate()->unverified()->create();
        $candidate->update([
            'name' => 'Updated Name',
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
        $this->assertNull($fresh->email_verified_at);
        $this->assertNull($fresh->oauth_provider);
        $this->assertNull($fresh->oauth_provider_id);
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertFalse($fresh->isSuperAdmin());
        $this->assertFalse($fresh->hasAnyActiveCompanyMembership());

        // Hidden attributes never leak when User is serialized.
        $serialized = $fresh->toArray();
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
        $this->assertArrayNotHasKey('oauth_provider_id', $serialized);
        $this->assertArrayNotHasKey('two_factor_secret', $serialized);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $serialized);

        // CompanyMembership mass-assignment blocks company_id, user_id, role_id, and status tampering.
        $recruiter = User::factory()->memberOf($companyA, RoleName::Recruiter)->create();
        /** @var CompanyMembership $membership */
        $membership = $recruiter->activeMembershipFor($companyA);
        $originalRoleId = $membership->role_id;

        $membership->update([
            'job_title' => 'Senior Recruiter',
            'company_id' => $companyB->id,
            'user_id' => $candidate->id,
            'role_id' => 999,
            'status' => MembershipStatus::Removed->value,
        ]);

        $freshMembership = $membership->fresh();
        $this->assertSame('Senior Recruiter', $freshMembership->job_title);
        $this->assertSame($companyA->id, $freshMembership->company_id);
        $this->assertSame($recruiter->id, $freshMembership->user_id);
        $this->assertSame($originalRoleId, $freshMembership->role_id);
        $this->assertSame(MembershipStatus::Active, $freshMembership->status);
    }

    public function test_company_memberships_are_isolated_across_companies(): void
    {
        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        $ownerA = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $adminA = User::factory()->memberOf($companyA, RoleName::Administrator)->create();
        $hrA = User::factory()->memberOf($companyA, RoleName::HrManager)->create();
        $recruiterA = User::factory()->memberOf($companyA, RoleName::Recruiter)->create();

        $recruiterB = User::factory()->memberOf($companyB, RoleName::Recruiter)->create();
        $membershipB = $recruiterB->activeMembershipFor($companyB);

        foreach ([$ownerA, $adminA, $hrA, $recruiterA] as $actor) {
            $this->assertFalse($actor->can('viewAny', [CompanyMembership::class, $companyB]));
            $this->assertFalse($actor->can('view', $membershipB));
            $this->assertFalse($actor->can('assignRole', [$membershipB, RoleName::HrManager]));
            $this->assertFalse($actor->can('suspend', $membershipB));
            $this->assertFalse($actor->can('remove', $membershipB));
        }

        // Dual-company actor: Founder in Company A, Recruiter in Company B.
        // Ownership in Company A must NEVER grant team management authority in Company B.
        $founderInARecruiterInB = User::factory()
            ->memberOf($companyA, RoleName::CompanyOwner)
            ->memberOf($companyB, RoleName::Recruiter)
            ->create();

        $this->assertTrue($founderInARecruiterInB->can('view', $membershipB));
        $this->assertFalse($founderInARecruiterInB->can('assignRole', [$membershipB, RoleName::HrManager]));
        $this->assertFalse($founderInARecruiterInB->can('suspend', $membershipB));
        $this->assertFalse($founderInARecruiterInB->can('remove', $membershipB));
    }

    public function test_super_admin_target_is_protected_from_all_company_roles_and_candidates(): void
    {
        $company = Company::factory()->active()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $actors = [
            User::factory()->memberOf($company, RoleName::CompanyOwner)->create(),
            User::factory()->memberOf($company, RoleName::Administrator)->create(),
            User::factory()->memberOf($company, RoleName::HrManager)->create(),
            User::factory()->memberOf($company, RoleName::Recruiter)->create(),
            User::factory()->candidate()->create(),
        ];

        foreach ($actors as $actor) {
            $this->assertFalse($actor->can('view', $superAdmin));
            $this->assertFalse($actor->can('update', $superAdmin));
        }
    }

    public function test_administrator_cannot_modify_suspend_or_remove_founder_peer_administrator_or_self(): void
    {
        $company = Company::factory()->active()->create();

        $founder = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $adminA = User::factory()->memberOf($company, RoleName::Administrator)->create();
        $adminB = User::factory()->memberOf($company, RoleName::Administrator)->create();
        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();

        $founderMembership = $founder->activeMembershipFor($company);
        $adminAMembership = $adminA->activeMembershipFor($company);
        $adminBMembership = $adminB->activeMembershipFor($company);
        $recruiterMembership = $recruiter->activeMembershipFor($company);

        // Administrator can manage HR Manager / Recruiter colleagues within role ceiling.
        $this->assertTrue($adminA->can('viewAny', [CompanyMembership::class, $company]));
        $this->assertTrue($adminA->can('view', $founderMembership));
        $this->assertTrue($adminA->can('view', $adminBMembership));
        $this->assertTrue($adminA->can('view', $recruiterMembership));
        $this->assertTrue($adminA->can('assignRole', [$recruiterMembership, RoleName::HrManager]));
        $this->assertTrue($adminA->can('assignRole', [$recruiterMembership, RoleName::Recruiter]));
        $this->assertTrue($adminA->can('suspend', $recruiterMembership));
        $this->assertTrue($adminA->can('remove', $recruiterMembership));

        // Founder protection.
        $this->assertFalse($adminA->can('assignRole', [$founderMembership, RoleName::HrManager]));
        $this->assertFalse($adminA->can('suspend', $founderMembership));
        $this->assertFalse($adminA->can('remove', $founderMembership));

        // Peer Administrator governance.
        $this->assertFalse($adminA->can('assignRole', [$adminBMembership, RoleName::Recruiter]));
        $this->assertFalse($adminA->can('assignRole', [$adminBMembership, RoleName::HrManager]));
        $this->assertFalse($adminA->can('suspend', $adminBMembership));
        $this->assertFalse($adminA->can('remove', $adminBMembership));

        // Unsafe self-removal/suspension and self-demotion blocked.
        $this->assertFalse($adminA->can('suspend', $adminAMembership));
        $this->assertFalse($adminA->can('remove', $adminAMembership));
        $this->assertFalse($adminA->can('assignRole', [$adminAMembership, RoleName::Recruiter]));

        // Privilege ceiling: Administrator cannot promote anyone to Administrator, Founder, SuperAdmin, or Candidate.
        $this->assertFalse($adminA->can('assignRole', [$recruiterMembership, RoleName::Administrator]));
        $this->assertFalse($adminA->can('assignRole', [$recruiterMembership, RoleName::CompanyOwner]));
        $this->assertFalse($adminA->can('assignRole', [$recruiterMembership, RoleName::SuperAdmin]));
        $this->assertFalse($adminA->can('assignRole', [$recruiterMembership, RoleName::Candidate]));
    }

    public function test_founder_can_manage_administrators_and_staff_with_self_removal_and_last_owner_protections(): void
    {
        $company = Company::factory()->active()->create();

        $founder = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $admin = User::factory()->memberOf($company, RoleName::Administrator)->create();
        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();

        $founderMembership = $founder->activeMembershipFor($company);
        $adminMembership = $admin->activeMembershipFor($company);
        $recruiterMembership = $recruiter->activeMembershipFor($company);

        // Founder can manage Administrators and Recruiters.
        $this->assertTrue($founder->can('assignRole', [$adminMembership, RoleName::HrManager]));
        $this->assertTrue($founder->can('suspend', $adminMembership));
        $this->assertTrue($founder->can('remove', $adminMembership));
        $this->assertTrue($founder->can('assignRole', [$recruiterMembership, RoleName::Administrator]));
        $this->assertTrue($founder->can('assignRole', [$recruiterMembership, RoleName::CompanyOwner]));
        $this->assertTrue($founder->can('remove', $recruiterMembership));
        $this->assertFalse($founder->can('assignRole', [$recruiterMembership, RoleName::SuperAdmin]));
        $this->assertFalse($founder->can('assignRole', [$recruiterMembership, RoleName::Candidate]));

        // Last active Founder cannot be demoted, suspended, or self-removed.
        $this->assertFalse($founder->can('assignRole', [$founderMembership, RoleName::Administrator]));
        $this->assertFalse($founder->can('suspend', $founderMembership));
        $this->assertFalse($founder->can('remove', $founderMembership));

        // With a second active Founder, Founder A can demote/remove Founder B, but still cannot self-remove.
        $coFounder = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $coFounderMembership = $coFounder->activeMembershipFor($company);

        $this->assertTrue($founder->can('assignRole', [$coFounderMembership, RoleName::Administrator]));
        $this->assertTrue($founder->can('suspend', $coFounderMembership));
        $this->assertTrue($founder->can('remove', $coFounderMembership));
        $this->assertFalse($founder->can('remove', $founderMembership));
    }

    public function test_hr_manager_and_recruiter_can_view_colleagues_but_cannot_manage_staff_roles(): void
    {
        $company = Company::factory()->active()->create();

        $hrManager = User::factory()->memberOf($company, RoleName::HrManager)->create();
        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();

        $hrMembership = $hrManager->activeMembershipFor($company);
        $recruiterMembership = $recruiter->activeMembershipFor($company);

        $this->assertTrue($hrManager->can('view', $recruiterMembership));
        $this->assertTrue($recruiter->can('view', $hrMembership));

        foreach ([$hrManager, $recruiter] as $actor) {
            $target = $actor->is($hrManager) ? $recruiterMembership : $hrMembership;
            $this->assertFalse($actor->can('assignRole', [$target, RoleName::Recruiter]));
            $this->assertFalse($actor->can('suspend', $target));
            $this->assertFalse($actor->can('remove', $target));
        }
    }

    public function test_super_admin_bypass_preserves_explicit_scoping_and_business_invariants(): void
    {
        $companyA = Company::factory()->pending()->create();
        $companyB = Company::factory()->active()->create();

        $superAdmin = User::factory()->superAdmin()->create();
        $memberA = User::factory()->memberOf($companyA, RoleName::CompanyOwner)->create();
        $candidate = User::factory()->candidate()->create();

        // SuperAdmin bypasses policies via Gate::before even with zero role permissions.
        $this->assertSame([], $superAdmin->getAllPermissions()->pluck('name')->all());
        $this->assertTrue($superAdmin->can('view', $memberA));
        $this->assertTrue($superAdmin->can('view', $candidate));

        // Explicit tenant queries and company lifecycle invariants remain intact under SuperAdmin context.
        $this->actingAs($superAdmin);
        $this->assertFalse($companyA->canOperate());
        $this->assertTrue($companyB->canOperate());
        $this->assertSame(
            [$memberA->id],
            CompanyMembership::query()->forCompany($companyA)->pluck('user_id')->all(),
        );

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
