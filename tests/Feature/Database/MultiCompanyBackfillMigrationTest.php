<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Verifies the CORE-06B expand/backfill/contract migrations handle legacy
 * single-company data, Candidate accounts, anomalies (roleless users, orphaned
 * company references, multiple company roles, company roles without company_id),
 * SuperAdmin preservation, and lossy-rollback refusal.
 */
final class MultiCompanyBackfillMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Run real migrations outside a wrapping test transaction so SQLite DDL
        // (table rebuilds + PRAGMA foreign_keys) behaves identically to runtime.
        Artisan::call('migrate:fresh');
    }

    private function backfillMigration(): object
    {
        return require database_path('migrations/2026_12_23_000002_backfill_company_memberships_and_candidate_profiles.php');
    }

    private function dropCompanyIdMigration(): object
    {
        return require database_path('migrations/2026_12_23_000003_drop_company_id_from_users_table.php');
    }

    public function test_users_company_id_column_is_removed_after_contract_migration(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'company_id'));
        $this->assertTrue(Schema::hasTable('company_memberships'));
        $this->assertTrue(Schema::hasTable('candidate_profiles'));
    }

    public function test_backfill_migrates_legacy_company_and_candidate_records_and_handles_anomalies_explicitly(): void
    {
        $this->seed(RoleSeeder::class);
        Log::spy();

        // Re-add nullable users.company_id (without FK constraint so we can also simulate an orphaned company_id).
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_id')->nullable();
        });

        $company = Company::factory()->active()->create();

        $ownerRole = Role::findByName(RoleName::CompanyOwner->value, 'web');
        $adminRole = Role::findByName(RoleName::Administrator->value, 'web');
        $recruiterRole = Role::findByName(RoleName::Recruiter->value, 'web');
        $candidateRole = Role::findByName(RoleName::Candidate->value, 'web');
        $superAdminRole = Role::findByName(RoleName::SuperAdmin->value, 'web');

        // 1) Normal legacy company owner (must get CompanyMembership, NOT CandidateProfile).
        $legacyOwner = User::factory()->create(['job_title' => 'CEO']);
        DB::table('users')->where('id', $legacyOwner->id)->update(['company_id' => $company->id]);
        DB::table('model_has_roles')->insert([
            'role_id' => $ownerRole->id,
            'model_type' => User::class,
            'model_id' => $legacyOwner->id,
        ]);

        // 2) Normal legacy candidate (must get CandidateProfile, NOT CompanyMembership).
        $legacyCandidate = User::factory()->create();
        DB::table('model_has_roles')->insert([
            'role_id' => $candidateRole->id,
            'model_type' => User::class,
            'model_id' => $legacyCandidate->id,
        ]);

        // 3) Legacy SuperAdmin (must stay in model_has_roles, no membership, no candidate profile).
        $legacySuperAdmin = User::factory()->create();
        DB::table('model_has_roles')->insert([
            'role_id' => $superAdminRole->id,
            'model_type' => User::class,
            'model_id' => $legacySuperAdmin->id,
        ]);

        // 4) Anomaly: roleless user with company_id -> skipped + warning logged (no fabricated role).
        $rolelessWithCompany = User::factory()->create();
        DB::table('users')->where('id', $rolelessWithCompany->id)->update(['company_id' => $company->id]);

        // 5) Anomaly: orphaned company_id -> skipped + warning logged.
        $orphanedCompanyUser = User::factory()->create();
        DB::table('users')->where('id', $orphanedCompanyUser->id)->update(['company_id' => 999999]);
        DB::table('model_has_roles')->insert([
            'role_id' => $recruiterRole->id,
            'model_type' => User::class,
            'model_id' => $orphanedCompanyUser->id,
        ]);

        // 6) Anomaly: user with multiple company roles -> deterministic precedence (administrator > recruiter) + warning.
        $multiRoleUser = User::factory()->create(['job_title' => 'Ops Lead']);
        DB::table('users')->where('id', $multiRoleUser->id)->update(['company_id' => $company->id]);
        DB::table('model_has_roles')->insert([
            ['role_id' => $recruiterRole->id, 'model_type' => User::class, 'model_id' => $multiRoleUser->id],
            ['role_id' => $adminRole->id, 'model_type' => User::class, 'model_id' => $multiRoleUser->id],
        ]);

        // 7) Anomaly: user with company role but company_id = null -> logged & role pivot left untouched.
        $companyRoleWithoutCompany = User::factory()->create();
        DB::table('model_has_roles')->insert([
            'role_id' => $recruiterRole->id,
            'model_type' => User::class,
            'model_id' => $companyRoleWithoutCompany->id,
        ]);

        // Execute backfill migration (twice to confirm idempotency).
        $migration = $this->backfillMigration();
        $migration->up();
        $migration->up();

        // Assertions for normal users:
        $this->assertDatabaseHas('company_memberships', [
            'user_id' => $legacyOwner->id,
            'company_id' => $company->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
            'job_title' => 'CEO',
        ]);
        $this->assertDatabaseMissing('candidate_profiles', ['user_id' => $legacyOwner->id]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $legacyOwner->id, 'role_id' => $ownerRole->id]);

        $this->assertDatabaseHas('candidate_profiles', [
            'user_id' => $legacyCandidate->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $legacyCandidate->id]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $legacyCandidate->id, 'role_id' => $candidateRole->id]);

        // SuperAdmin preserved in model_has_roles:
        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $legacySuperAdmin->id,
            'role_id' => $superAdminRole->id,
        ]);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $legacySuperAdmin->id]);
        $this->assertDatabaseMissing('candidate_profiles', ['user_id' => $legacySuperAdmin->id]);

        // Anomalies handled cleanly:
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $rolelessWithCompany->id]);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $orphanedCompanyUser->id]);
        $this->assertDatabaseHas('company_memberships', [
            'user_id' => $multiRoleUser->id,
            'company_id' => $company->id,
            'role_id' => $adminRole->id, // administrator wins over recruiter
            'job_title' => 'Ops Lead',
        ]);
        $this->assertDatabaseMissing('company_memberships', ['user_id' => $companyRoleWithoutCompany->id]);
        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $companyRoleWithoutCompany->id,
            'role_id' => $recruiterRole->id,
        ]);

        Log::shouldHaveReceived('warning')->atLeast()->times(4);
    }

    public function test_backfill_rollback_refuses_lossy_rollback_when_user_has_multiple_memberships_and_succeeds_for_single_membership(): void
    {
        $this->seed(RoleSeeder::class);

        $companyA = Company::factory()->active()->create();
        $companyB = Company::factory()->active()->create();

        // Single-membership user rolls back cleanly after restoring users.company_id.
        $singleUser = User::factory()->memberOf($companyA, RoleName::HrManager)->create();

        $this->dropCompanyIdMigration()->down();
        $this->assertTrue(Schema::hasColumn('users', 'company_id'));

        $this->backfillMigration()->down();
        $this->assertSame($companyA->id, (int) DB::table('users')->where('id', $singleUser->id)->value('company_id'));

        // Re-apply up to test multi-membership refusal.
        $this->backfillMigration()->up();

        // Give user a second membership -> rollback MUST refuse to prevent silent data loss.
        User::factory()
            ->memberOf($companyA, RoleName::Administrator)
            ->memberOf($companyB, RoleName::Recruiter)
            ->create();

        $this->expectException(RuntimeException::class);
        $this->backfillMigration()->down();
    }
}
