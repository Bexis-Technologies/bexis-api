<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Identity\Enums\Permission as PermissionEnum;
use App\Modules\Identity\Enums\RoleName;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Verifies RoleSeeder stays a faithful, idempotent projection of the RoleName
 * and Permission enums across all six platform roles.
 */
final class RoleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_all_roles_and_permissions_on_the_web_guard(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertEqualsCanonicalizing(
            RoleName::values(),
            Role::query()->where('guard_name', 'web')->pluck('name')->all(),
        );

        $this->assertEqualsCanonicalizing(
            PermissionEnum::values(),
            Permission::query()->where('guard_name', 'web')->pluck('name')->all(),
        );
    }

    public function test_each_role_receives_its_exact_declared_permission_matrix(): void
    {
        $this->seed(RoleSeeder::class);

        foreach (RoleName::cases() as $roleName) {
            $role = Role::findByName($roleName->value, 'web');

            $expected = array_map(
                static fn (PermissionEnum $permission): string => $permission->value,
                $roleName->permissions(),
            );

            $this->assertEqualsCanonicalizing(
                $expected,
                $role->permissions()->pluck('name')->all(),
                "Permission matrix mismatch for role [{$roleName->value}].",
            );
        }
    }

    public function test_super_admin_has_no_direct_role_permissions_in_database(): void
    {
        $this->seed(RoleSeeder::class);

        $superAdmin = Role::findByName(RoleName::SuperAdmin->value, 'web');

        $this->assertSame([], RoleName::SuperAdmin->permissions());
        $this->assertSame(
            0,
            DB::table('role_has_permissions')->where('role_id', $superAdmin->id)->count(),
        );
    }

    public function test_key_role_boundaries_match_product_rules(): void
    {
        $this->seed(RoleSeeder::class);

        $founder = Role::findByName(RoleName::CompanyOwner->value, 'web');
        $admin = Role::findByName(RoleName::Administrator->value, 'web');
        $hrManager = Role::findByName(RoleName::HrManager->value, 'web');
        $recruiter = Role::findByName(RoleName::Recruiter->value, 'web');
        $candidate = Role::findByName(RoleName::Candidate->value, 'web');

        // 1. Only Founder can invite Administrators or manage billing/ownership.
        $this->assertTrue($founder->hasPermissionTo(PermissionEnum::TeamInviteAdministrator->value));
        $this->assertTrue($founder->hasPermissionTo(PermissionEnum::CompanyBillingManage->value));
        $this->assertTrue($founder->hasPermissionTo(PermissionEnum::CompanyOwnershipTransfer->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::TeamInviteAdministrator->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::CompanyBillingManage->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::CompanyOwnershipTransfer->value));

        // 2. HR Manager can invite Recruiters and update Company Intelligence, but not other staff roles/company settings.
        $this->assertTrue($hrManager->hasPermissionTo(PermissionEnum::TeamInviteRecruiter->value));
        $this->assertTrue($hrManager->hasPermissionTo(PermissionEnum::CompanyIntelligenceUpdate->value));
        $this->assertFalse($hrManager->hasPermissionTo(PermissionEnum::TeamInviteHrManager->value));
        $this->assertFalse($hrManager->hasPermissionTo(PermissionEnum::TeamInviteAdministrator->value));
        $this->assertFalse($hrManager->hasPermissionTo(PermissionEnum::TeamRolesAssign->value));
        $this->assertFalse($hrManager->hasPermissionTo(PermissionEnum::TeamMembersRemove->value));
        $this->assertFalse($hrManager->hasPermissionTo(PermissionEnum::CompanyUpdate->value));
        $this->assertFalse($hrManager->hasPermissionTo(PermissionEnum::CompanySettings->value));

        // 3. Recruiter can create and edit draft jobs, but cannot edit live jobs, publish, delete, or decide hires.
        $this->assertTrue($recruiter->hasPermissionTo(PermissionEnum::JobsCreate->value));
        $this->assertTrue($recruiter->hasPermissionTo(PermissionEnum::JobsUpdateDraft->value));
        $this->assertTrue($recruiter->hasPermissionTo(PermissionEnum::ApplicantsReview->value));
        $this->assertTrue($recruiter->hasPermissionTo(PermissionEnum::HiresRecommend->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::JobsUpdate->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::JobsPublish->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::JobsDelete->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::ApplicantsManage->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::HiresDecide->value));

        // 4. Administrator can view applicants, but cannot review, manage stages, make hiring decisions, or touch assessments/evidence/interviews/job writes.
        $this->assertTrue($admin->hasPermissionTo(PermissionEnum::CompanyUpdate->value));
        $this->assertTrue($admin->hasPermissionTo(PermissionEnum::CompanySettings->value));
        $this->assertTrue($admin->hasPermissionTo(PermissionEnum::ApplicantsView->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::ApplicantsReview->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::ApplicantsManage->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::HiresRecommend->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::HiresDecide->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::AssessmentsView->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::EvidenceView->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::InterviewsView->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::JobsCreate->value));
        $this->assertFalse($admin->hasPermissionTo(PermissionEnum::JobsUpdateDraft->value));

        // 5. Additional Recruiter negative boundaries.
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::AssessmentsManage->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::CompanyIntelligenceUpdate->value));
        $this->assertFalse($recruiter->hasPermissionTo(PermissionEnum::TeamInviteRecruiter->value));

        // 6. Candidate has strictly self-scoped candidate.* permissions and zero company permissions.
        $candidatePermissions = $candidate->permissions()->pluck('name')->all();
        $this->assertNotEmpty($candidatePermissions);
        foreach ($candidatePermissions as $permission) {
            $this->assertStringStartsWith('candidate.', $permission);
        }
        $this->assertFalse($candidate->hasPermissionTo(PermissionEnum::CompanyView->value));
        $this->assertFalse($founder->hasPermissionTo(PermissionEnum::CandidateProfileView->value));

        // 7. Company-admin global password reset capability is removed (password recovery is owner-controlled).
        $this->assertFalse(Permission::query()->where('name', 'account.reset_password')->exists());

        // 8. Independent exact counts for all 6 roles (catches accidental additions/removals in RoleName::permissions()).
        $this->assertCount(33, $founder->permissions);
        $this->assertCount(13, $admin->permissions);
        $this->assertCount(24, $hrManager->permissions);
        $this->assertCount(16, $recruiter->permissions);
        $this->assertCount(9, $candidate->permissions);
        $this->assertCount(42, Permission::query()->get());
    }

    public function test_invitable_roles_exclude_super_admin_company_owner_and_candidate(): void
    {
        $invitable = RoleName::invitable();

        $this->assertNotContains(RoleName::SuperAdmin, $invitable);
        $this->assertNotContains(RoleName::CompanyOwner, $invitable);
        $this->assertNotContains(RoleName::Candidate, $invitable);
        $this->assertEqualsCanonicalizing(
            [RoleName::Administrator, RoleName::HrManager, RoleName::Recruiter],
            $invitable,
        );
    }

    public function test_role_seeder_is_idempotent(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertSame(count(RoleName::cases()), Role::query()->count());
        $this->assertSame(count(PermissionEnum::cases()), Permission::query()->count());
    }
}
