<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenancy and permission coverage for CompanyPolicy across all six roles.
 *
 * Every company ability enforces both company membership (users.company_id)
 * and the corresponding Spatie permission. Super Admins bypass every policy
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

        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        $this->assertTrue($recruiter->can('view', $company));
        $this->assertFalse($recruiter->can('view', $other));
    }

    public function test_founder_has_full_company_abilities_for_own_company_only(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $owner = User::factory()->owner()->create(['company_id' => $company->id]);

        foreach (['view', 'update', 'manageSettings', 'viewIntelligence', 'updateIntelligence', 'manageBilling', 'transferOwnership'] as $ability) {
            $this->assertTrue($owner->can($ability, $company), "Founder should be able to [{$ability}] own company.");
            $this->assertFalse($owner->can($ability, $other), "Founder must not be able to [{$ability}] another company.");
        }
    }

    public function test_administrator_can_manage_company_settings_and_intelligence_but_not_billing_or_ownership(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $admin = User::factory()->administrator()->create(['company_id' => $company->id]);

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
        $hrManager = User::factory()->hrManager()->create(['company_id' => $company->id]);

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
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        $this->assertTrue($recruiter->can('view', $company));
        $this->assertTrue($recruiter->can('viewIntelligence', $company));

        $this->assertFalse($recruiter->can('update', $company));
        $this->assertFalse($recruiter->can('manageSettings', $company));
        $this->assertFalse($recruiter->can('updateIntelligence', $company));
        $this->assertFalse($recruiter->can('manageBilling', $company));
        $this->assertFalse($recruiter->can('transferOwnership', $company));
    }

    public function test_candidate_and_roleless_users_cannot_access_any_company(): void
    {
        $company = Company::factory()->create();

        $candidate = User::factory()->candidate()->create();
        $misconfiguredCandidate = User::factory()->candidate()->create(['company_id' => $company->id]);
        $rolelessMember = User::factory()->create(['company_id' => $company->id]);
        $ownerWithoutCompany = User::factory()->owner()->create(['company_id' => null]);

        foreach ([$candidate, $misconfiguredCandidate, $rolelessMember, $ownerWithoutCompany] as $user) {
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
        $founder = User::factory()->owner()->create(['company_id' => $company->id]);
        $administrator = User::factory()->administrator()->create(['company_id' => $company->id]);
        $hrManager = User::factory()->hrManager()->create(['company_id' => $company->id]);
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);
        $candidate = User::factory()->candidate()->create();

        $this->assertTrue($superAdmin->can('access-admin-panel'));
        $this->assertFalse($founder->can('access-admin-panel'));
        $this->assertFalse($administrator->can('access-admin-panel'));
        $this->assertFalse($hrManager->can('access-admin-panel'));
        $this->assertFalse($recruiter->can('access-admin-panel'));
        $this->assertFalse($candidate->can('access-admin-panel'));
    }

    public function test_for_company_scope_constrains_a_query(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();

        User::factory()->count(2)->create(['company_id' => $company->id]);
        User::factory()->create(['company_id' => $other->id]);
        User::factory()->candidate()->create();

        $this->assertSame(
            2,
            User::query()->forCompany($company)->count(),
        );
        $this->assertSame(
            1,
            User::query()->forCompany($other->id)->count(),
        );
    }
}
