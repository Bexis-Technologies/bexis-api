<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenancy coverage for CompanyPolicy.
 *
 * The policy is the single place that decides whether a user may view or
 * change a company. Super Admins bypass every policy via Gate::before.
 */
final class CompanyPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_view_only_their_own_company(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();

        $member = User::factory()->create(['company_id' => $company->id]);

        $this->assertTrue($member->can('view', $company));
        $this->assertFalse($member->can('view', $other));
    }

    public function test_an_owner_can_update_their_company(): void
    {
        $company = Company::factory()->create();
        $owner = User::factory()->owner()->create(['company_id' => $company->id]);

        $this->assertTrue($owner->can('update', $company));
    }

    public function test_a_non_administrative_member_cannot_update_the_company(): void
    {
        $company = Company::factory()->create();
        $recruiter = User::factory()->recruiter()->create(['company_id' => $company->id]);

        $this->assertFalse($recruiter->can('update', $company));
    }

    public function test_an_owner_cannot_update_another_company(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $owner = User::factory()->owner()->create(['company_id' => $company->id]);

        $this->assertFalse($owner->can('update', $other));
    }

    public function test_an_administrator_attached_to_a_company_can_update_it(): void
    {
        $company = Company::factory()->create();
        $administrator = User::factory()->administrator()->create(['company_id' => $company->id]);

        $this->assertTrue($administrator->can('update', $company));
    }

    public function test_a_super_admin_can_view_and_update_any_company(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->superAdmin()->create();

        $this->assertTrue($admin->can('view', $company));
        $this->assertTrue($admin->can('update', $company));
    }

    public function test_a_super_admin_passes_the_admin_panel_gate(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $member = User::factory()->create();

        $this->assertTrue($admin->can('access-admin-panel'));
        $this->assertFalse($member->can('access-admin-panel'));
    }

    public function test_for_company_scope_constrains_a_query(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();

        User::factory()->count(2)->create(['company_id' => $company->id]);
        User::factory()->create(['company_id' => $other->id]);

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
