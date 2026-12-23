<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenancy and permission coverage for CompanyPolicy under multi-company
 * memberships (`company_memberships.role_id`).
 *
 * Every company ability evaluates the user's active membership for THAT
 * specific company — never global User roles. Super Admins bypass every policy
 * via Gate::before in IdentityServiceProvider.
 */
final class CompanyPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_a_company_member_can_view_only_their_own_company(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();

        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();

        $this->assertTrue($recruiter->can('view', $company));
        $this->assertFalse($recruiter->can('view', $other));
    }

    public function test_founder_has_full_company_abilities_for_own_company_only(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $owner = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();

        foreach (['view', 'update', 'manageSettings', 'viewIntelligence', 'updateIntelligence', 'manageBilling', 'transferOwnership'] as $ability) {
            $this->assertTrue($owner->can($ability, $company), "Founder should be able to [{$ability}] own company.");
            $this->assertFalse($owner->can($ability, $other), "Founder must not be able to [{$ability}] another company.");
        }
    }

    public function test_administrator_can_manage_company_settings_and_intelligence_but_not_billing_or_ownership(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $admin = User::factory()->memberOf($company, RoleName::Administrator)->create();

        $this->assertTrue($admin->can('view', $company));
        $this->assertTrue($admin->can('update', $company));
        $this->assertTrue($admin->can('manageSettings', $company));
        $this->assertTrue($admin->can('viewIntelligence', $company));
        $this->assertTrue($admin->can('updateIntelligence', $company));

        $this->assertFalse($admin->can('manageBilling', $company));
        $this->assertFalse($admin->can('transferOwnership', $company));

        $this->assertFalse($admin->can('view', $other));
        $this->assertFalse($admin->can('update', $other));
    }

    public function test_hr_manager_can_view_company_and_update_intelligence_but_not_company_profile_settings_or_billing(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $hrManager = User::factory()->memberOf($company, RoleName::HrManager)->create();

        $this->assertTrue($hrManager->can('view', $company));
        $this->assertTrue($hrManager->can('viewIntelligence', $company));
        $this->assertTrue($hrManager->can('updateIntelligence', $company));

        $this->assertFalse($hrManager->can('update', $company));
        $this->assertFalse($hrManager->can('manageSettings', $company));
        $this->assertFalse($hrManager->can('manageBilling', $company));
        $this->assertFalse($hrManager->can('transferOwnership', $company));

        $this->assertFalse($hrManager->can('view', $other));
        $this->assertFalse($hrManager->can('updateIntelligence', $other));
    }

    public function test_recruiter_can_view_company_and_intelligence_but_cannot_modify_them(): void
    {
        $company = Company::factory()->create();
        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();

        $this->assertTrue($recruiter->can('view', $company));
        $this->assertTrue($recruiter->can('viewIntelligence', $company));

        $this->assertFalse($recruiter->can('update', $company));
        $this->assertFalse($recruiter->can('manageSettings', $company));
        $this->assertFalse($recruiter->can('updateIntelligence', $company));
        $this->assertFalse($recruiter->can('manageBilling', $company));
        $this->assertFalse($recruiter->can('transferOwnership', $company));
    }

    public function test_candidate_only_and_inactive_membership_users_cannot_access_company(): void
    {
        $company = Company::factory()->create();

        $candidate = User::factory()->candidate()->create();
        $suspendedMember = User::factory()->memberOf($company, RoleName::CompanyOwner, MembershipStatus::Suspended)->create();
        $removedMember = User::factory()->memberOf($company, RoleName::CompanyOwner, MembershipStatus::Removed)->create();
        $plainUser = User::factory()->create();

        foreach ([$candidate, $suspendedMember, $removedMember, $plainUser] as $user) {
            $this->assertFalse($user->can('view', $company));
            $this->assertFalse($user->can('update', $company));
            $this->assertFalse($user->can('manageSettings', $company));
            $this->assertFalse($user->can('updateIntelligence', $company));
            $this->assertFalse($user->can('manageBilling', $company));
        }
    }

    public function test_a_super_admin_can_view_and_update_any_company(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->superAdmin()->create();

        $this->assertTrue($admin->can('view', $company));
        $this->assertTrue($admin->can('update', $company));
        $this->assertTrue($admin->can('manageSettings', $company));
        $this->assertTrue($admin->can('manageBilling', $company));
    }

    public function test_only_super_admin_passes_the_admin_panel_gate(): void
    {
        $company = Company::factory()->create();

        $superAdmin = User::factory()->superAdmin()->create();
        $founder = User::factory()->memberOf($company, RoleName::CompanyOwner)->create();
        $administrator = User::factory()->memberOf($company, RoleName::Administrator)->create();
        $hrManager = User::factory()->memberOf($company, RoleName::HrManager)->create();
        $recruiter = User::factory()->memberOf($company, RoleName::Recruiter)->create();
        $candidate = User::factory()->candidate()->create();

        $this->assertTrue($superAdmin->can('access-admin-panel'));
        $this->assertFalse($founder->can('access-admin-panel'));
        $this->assertFalse($administrator->can('access-admin-panel'));
        $this->assertFalse($hrManager->can('access-admin-panel'));
        $this->assertFalse($recruiter->can('access-admin-panel'));
        $this->assertFalse($candidate->can('access-admin-panel'));
    }

    public function test_for_company_scope_constrains_company_memberships_query(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();

        CompanyMembership::factory()->count(2)->for($company)->create();
        CompanyMembership::factory()->for($other)->create();
        User::factory()->candidate()->create();

        $this->assertSame(
            2,
            CompanyMembership::query()->forCompany($company)->count(),
        );
        $this->assertSame(
            1,
            CompanyMembership::query()->forCompany($other->id)->count(),
        );
    }
}
