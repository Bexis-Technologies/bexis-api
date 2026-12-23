<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contract phase (CORE-06B): drop the legacy single-company `users.company_id`
     * column and its destructive `ON DELETE CASCADE` foreign key now that all
     * data is backfilled into `company_memberships` and all application
     * dependencies have been removed.
     *
     * Safety guard: refuses to drop `users.company_id` if any user still has a
     * non-null `company_id` that was not backfilled into `company_memberships`,
     * preventing permanent loss of legacy tenant assignments.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'company_id')) {
            return;
        }

        if (Schema::hasTable('company_memberships')) {
            $unmigratedUsers = DB::table('users')
                ->whereNotNull('users.company_id')
                ->whereNotExists(static function ($query): void {
                    $query->selectRaw('1')
                        ->from('company_memberships')
                        ->whereColumn('company_memberships.user_id', 'users.id')
                        ->whereColumn('company_memberships.company_id', 'users.company_id');
                })
                ->count();

            if ($unmigratedUsers > 0) {
                throw new RuntimeException(
                    "Cannot drop users.company_id: {$unmigratedUsers} user(s) still reference a company_id without a matching company_memberships record. Resolve the skipped legacy records reported by 2026_12_23_000002 before re-running migrations."
                );
            }
        }

        $isSqlite = DB::getDriverName() === 'sqlite';

        if ($isSqlite) {
            Schema::disableForeignKeyConstraints();
        }

        try {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropForeign(['company_id']);
                $table->dropIndex(['company_id']);
                $table->dropColumn('company_id');
            });
        } finally {
            if ($isSqlite) {
                Schema::enableForeignKeyConstraints();
            }
        }
    }

    /**
     * Preflight guard mirrors 2026_12_23_000002::down() BEFORE re-adding
     * `users.company_id`, so a refused multi-step `migrate:rollback --step=3`
     * fails atomically without leaving the database half-rolled-back.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'company_id')) {
            return;
        }

        $this->assertRepresentableInLegacySchema();

        $isSqlite = DB::getDriverName() === 'sqlite';

        if ($isSqlite) {
            Schema::disableForeignKeyConstraints();
        }

        try {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreignId('company_id')
                    ->nullable()
                    ->constrained('companies')
                    ->nullOnDelete();
                $table->index('company_id');
            });
        } finally {
            if ($isSqlite) {
                Schema::enableForeignKeyConstraints();
            }
        }
    }

    private function assertRepresentableInLegacySchema(): void
    {
        if (! Schema::hasTable('company_memberships') || ! Schema::hasTable('candidate_profiles')) {
            return;
        }

        $multiMembershipUsers = DB::table('company_memberships')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($multiMembershipUsers > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$multiMembershipUsers} user(s) have multiple company memberships that cannot be represented in single-company users.company_id."
            );
        }

        $dualIdentityUsers = DB::table('company_memberships')
            ->join('candidate_profiles', 'candidate_profiles.user_id', '=', 'company_memberships.user_id')
            ->distinct()
            ->count('company_memberships.user_id');

        if ($dualIdentityUsers > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$dualIdentityUsers} user(s) hold both a company membership and a CandidateProfile, which cannot be represented safely in the legacy schema."
            );
        }

        $nonActiveMemberships = DB::table('company_memberships')
            ->where('status', '!=', 'active')
            ->count();

        if ($nonActiveMemberships > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$nonActiveMemberships} suspended or removed company membership(s) cannot be represented without data loss in the legacy schema."
            );
        }

        $membershipsWithAuditMetadata = DB::table('company_memberships')
            ->where(static function ($query): void {
                $query->whereNotNull('invited_by')
                    ->orWhereNotNull('suspended_at')
                    ->orWhereNotNull('removed_at');
            })
            ->count();

        if ($membershipsWithAuditMetadata > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$membershipsWithAuditMetadata} company membership(s) carry invitation or lifecycle audit metadata that cannot be represented in the legacy schema."
            );
        }

        $divergentJobTitles = DB::table('company_memberships')
            ->join('users', 'users.id', '=', 'company_memberships.user_id')
            ->whereNotNull('company_memberships.job_title')
            ->where(static function ($query): void {
                $query->whereNull('users.job_title')
                    ->orWhereColumn('company_memberships.job_title', '!=', 'users.job_title');
            })
            ->count();

        if ($divergentJobTitles > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$divergentJobTitles} company membership(s) store per-company job titles that differ from users.job_title and would be lost."
            );
        }

        $nonActiveCandidates = DB::table('candidate_profiles')
            ->where('status', '!=', 'active')
            ->count();

        if ($nonActiveCandidates > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$nonActiveCandidates} non-active CandidateProfile record(s) cannot be represented in the legacy schema without unsuspending them."
            );
        }

        $candidatesWithSummary = DB::table('candidate_profiles')
            ->whereNotNull('summary')
            ->count();

        if ($candidatesWithSummary > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B schema: {$candidatesWithSummary} CandidateProfile record(s) contain summary data that would be lost in the legacy schema."
            );
        }

        if (DB::table('candidate_profiles')->exists()) {
            $candidateRoleExists = DB::table('roles')
                ->where('guard_name', 'web')
                ->where('name', RoleName::Candidate->value)
                ->exists();

            if (! $candidateRoleExists) {
                throw new RuntimeException(
                    'Cannot roll back CORE-06B schema: candidate role is missing from the roles table while candidate_profiles rows exist.'
                );
            }
        }
    }
};
