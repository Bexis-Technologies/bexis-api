<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Explicit precedence if a legacy user row unexpectedly carried multiple
     * company staff roles in `model_has_roles`.
     *
     * @var list<string>
     */
    private const array COMPANY_ROLE_PRECEDENCE = [
        'company_owner',
        'administrator',
        'hr_manager',
        'recruiter',
    ];

    /**
     * Backfill phase (CORE-06B): migrate legacy single-company (`users.company_id`)
     * and global `candidate` role assignments into `company_memberships` and
     * `candidate_profiles`.
     *
     * Handles anomalies explicitly rather than silently discarding or misassigning:
     * - Orphaned `users.company_id` (missing company row): logged & skipped.
     * - Roleless user with `company_id`: logged & skipped (never fabricates a role).
     * - Multiple company roles on one user: resolved deterministically by
     *   precedence and logged.
     * - Company role on user with `company_id = null`: logged & left untouched.
     * - `super_admin` remains untouched in `model_has_roles`.
     */
    public function up(): void
    {
        if (! Schema::hasTable('company_memberships') || ! Schema::hasTable('candidate_profiles')) {
            return;
        }

        $now = now();
        $userMorphTypes = array_values(array_unique([
            User::class,
            'App\\Models\\User',
        ]));

        DB::transaction(function () use ($now, $userMorphTypes): void {
            /** @var array<string, int> $rolesByName */
            $rolesByName = DB::table('roles')
                ->where('guard_name', 'web')
                ->pluck('id', 'name')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $hasCompanyIdColumn = Schema::hasColumn('users', 'company_id');
            $hasLegacyCompanyUsers = $hasCompanyIdColumn
                && DB::table('users')->whereNotNull('company_id')->exists();

            if ($hasLegacyCompanyUsers) {
                $missingCompanyRoles = array_values(array_diff(
                    self::COMPANY_ROLE_PRECEDENCE,
                    array_keys($rolesByName),
                ));

                if ($missingCompanyRoles !== []) {
                    throw new RuntimeException(
                        'Cannot run CORE-06B backfill: missing required company role(s) ['
                        .implode(', ', $missingCompanyRoles)
                        .'] in the roles table. Run `php artisan db:seed --class=RoleSeeder --force` before `php artisan migrate --force`.'
                    );
                }
            }

            $candidateRoleId = $rolesByName[RoleName::Candidate->value] ?? null;

            /** @var array<int, string> $companyRoleIdsToNames */
            $companyRoleIdsToNames = [];
            foreach (self::COMPANY_ROLE_PRECEDENCE as $roleName) {
                if (isset($rolesByName[$roleName])) {
                    $companyRoleIdsToNames[$rolesByName[$roleName]] = $roleName;
                }
            }

            $existingCompanyIds = array_flip(
                DB::table('companies')
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all()
            );

            $userColumns = $hasCompanyIdColumn
                ? ['id', 'company_id', 'job_title', 'created_at']
                : ['id', 'job_title', 'created_at'];

            DB::table('users')
                ->select($userColumns)
                ->chunkById(500, function ($users) use (
                    $now,
                    $userMorphTypes,
                    $candidateRoleId,
                    $companyRoleIdsToNames,
                    $existingCompanyIds,
                    $hasCompanyIdColumn,
                ): void {
                    $chunkUserIds = $users
                        ->pluck('id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->all();

                    if ($chunkUserIds === []) {
                        return;
                    }

                    /** @var array<int, list<int>> $userRoleIds */
                    $userRoleIds = [];
                    $pivotRows = DB::table('model_has_roles')
                        ->whereIn('model_type', $userMorphTypes)
                        ->whereIn('model_id', $chunkUserIds)
                        ->get(['model_id', 'role_id']);

                    foreach ($pivotRows as $pivot) {
                        $userRoleIds[(int) $pivot->model_id][] = (int) $pivot->role_id;
                    }

                    foreach ($users as $user) {
                        $userId = (int) $user->id;
                        $assignedRoleIds = array_values(array_unique($userRoleIds[$userId] ?? []));
                        $companyId = $hasCompanyIdColumn && $user->company_id !== null
                            ? (int) $user->company_id
                            : null;

                        // 1) Backfill independent CandidateProfile for users carrying the legacy candidate role.
                        if ($candidateRoleId !== null && in_array($candidateRoleId, $assignedRoleIds, true)) {
                            $profileExists = DB::table('candidate_profiles')
                                ->where('user_id', $userId)
                                ->exists();

                            if (! $profileExists) {
                                DB::table('candidate_profiles')->insert([
                                    'user_id' => $userId,
                                    'status' => 'active',
                                    'summary' => null,
                                    'created_at' => $user->created_at ?? $now,
                                    'updated_at' => $now,
                                ]);
                            }

                            DB::table('model_has_roles')
                                ->whereIn('model_type', $userMorphTypes)
                                ->where('model_id', $userId)
                                ->where('role_id', $candidateRoleId)
                                ->delete();
                        }

                        // 2) Resolve any legacy company staff roles attached to this user.
                        $assignedCompanyRoles = [];
                        foreach ($assignedRoleIds as $roleId) {
                            if (isset($companyRoleIdsToNames[$roleId])) {
                                $assignedCompanyRoles[$companyRoleIdsToNames[$roleId]] = $roleId;
                            }
                        }

                        if ($companyId === null) {
                            if ($assignedCompanyRoles !== []) {
                                Log::warning('CORE-06B backfill: user has company role(s) without company_id; leaving role pivot untouched.', [
                                    'user_id' => $userId,
                                    'roles' => array_keys($assignedCompanyRoles),
                                ]);
                            }

                            continue;
                        }

                        if (! isset($existingCompanyIds[$companyId])) {
                            Log::warning('CORE-06B backfill: user references missing company_id; skipped membership creation.', [
                                'user_id' => $userId,
                                'company_id' => $companyId,
                                'roles' => array_keys($assignedCompanyRoles),
                            ]);

                            continue;
                        }

                        if ($assignedCompanyRoles === []) {
                            Log::warning('CORE-06B backfill: user has company_id without any company staff role; skipped membership creation.', [
                                'user_id' => $userId,
                                'company_id' => $companyId,
                            ]);

                            continue;
                        }

                        $selectedRoleName = null;
                        foreach (self::COMPANY_ROLE_PRECEDENCE as $candidateName) {
                            if (isset($assignedCompanyRoles[$candidateName])) {
                                $selectedRoleName = $candidateName;
                                break;
                            }
                        }

                        if ($selectedRoleName === null) {
                            continue;
                        }

                        if (count($assignedCompanyRoles) > 1) {
                            Log::warning('CORE-06B backfill: user had multiple company roles; resolved using deterministic precedence.', [
                                'user_id' => $userId,
                                'company_id' => $companyId,
                                'roles' => array_keys($assignedCompanyRoles),
                                'selected_role' => $selectedRoleName,
                            ]);
                        }

                        $selectedRoleId = $assignedCompanyRoles[$selectedRoleName];

                        $membershipExists = DB::table('company_memberships')
                            ->where('user_id', $userId)
                            ->where('company_id', $companyId)
                            ->exists();

                        if (! $membershipExists) {
                            DB::table('company_memberships')->insert([
                                'user_id' => $userId,
                                'company_id' => $companyId,
                                'role_id' => $selectedRoleId,
                                'status' => 'active',
                                'job_title' => $user->job_title,
                                'invited_by' => null,
                                'joined_at' => $user->created_at ?? $now,
                                'suspended_at' => null,
                                'removed_at' => null,
                                'created_at' => $user->created_at ?? $now,
                                'updated_at' => $now,
                            ]);
                        }

                        // Remove the migrated company roles from global model_has_roles
                        // now that they are canonically represented in company_memberships.
                        DB::table('model_has_roles')
                            ->whereIn('model_type', $userMorphTypes)
                            ->where('model_id', $userId)
                            ->whereIn('role_id', array_values($assignedCompanyRoles))
                            ->delete();
                    }
                });
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Rollback safety: refuses lossy rollback before mutating any data if
     * `users.company_id` is absent or any existing membership / candidate state
     * cannot be represented faithfully by the legacy single-company schema.
     */
    public function down(): void
    {
        if (! Schema::hasTable('company_memberships') || ! Schema::hasTable('candidate_profiles')) {
            return;
        }

        if (! Schema::hasColumn('users', 'company_id')) {
            throw new RuntimeException(
                'Cannot roll back CORE-06B backfill: users.company_id does not exist. Roll back 2026_12_23_000003_drop_company_id_from_users_table first.'
            );
        }

        $this->assertRepresentableInLegacySchema();

        DB::transaction(function (): void {
            $candidateRoleId = DB::table('roles')
                ->where('guard_name', 'web')
                ->where('name', RoleName::Candidate->value)
                ->value('id');

            $profiles = DB::table('candidate_profiles')->get(['user_id']);
            if ($profiles->isNotEmpty() && $candidateRoleId === null) {
                throw new RuntimeException(
                    'Cannot roll back CORE-06B backfill: candidate role is missing from the roles table while candidate_profiles rows exist.'
                );
            }

            if ($candidateRoleId !== null) {
                foreach ($profiles as $profile) {
                    DB::table('model_has_roles')->insertOrIgnore([
                        'role_id' => (int) $candidateRoleId,
                        'model_type' => User::class,
                        'model_id' => (int) $profile->user_id,
                    ]);
                }
            }

            $memberships = DB::table('company_memberships')->get(['user_id', 'company_id', 'role_id']);
            foreach ($memberships as $membership) {
                DB::table('users')
                    ->where('id', (int) $membership->user_id)
                    ->whereNull('company_id')
                    ->update(['company_id' => (int) $membership->company_id]);

                DB::table('model_has_roles')->insertOrIgnore([
                    'role_id' => (int) $membership->role_id,
                    'model_type' => User::class,
                    'model_id' => (int) $membership->user_id,
                ]);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function assertRepresentableInLegacySchema(): void
    {
        $multiMembershipUsers = DB::table('company_memberships')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($multiMembershipUsers > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B backfill: {$multiMembershipUsers} user(s) have multiple company memberships that cannot be represented in single-company users.company_id."
            );
        }

        $dualIdentityUsers = DB::table('company_memberships')
            ->join('candidate_profiles', 'candidate_profiles.user_id', '=', 'company_memberships.user_id')
            ->distinct()
            ->count('company_memberships.user_id');

        if ($dualIdentityUsers > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B backfill: {$dualIdentityUsers} user(s) hold both a company membership and a CandidateProfile, which would cause a dual-role lockout in the legacy schema."
            );
        }

        $nonActiveMemberships = DB::table('company_memberships')
            ->where('status', '!=', 'active')
            ->count();

        if ($nonActiveMemberships > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B backfill: {$nonActiveMemberships} suspended or removed company membership(s) cannot be represented without data loss in the legacy schema."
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
                "Cannot roll back CORE-06B backfill: {$membershipsWithAuditMetadata} company membership(s) carry invitation or lifecycle audit metadata that cannot be represented in the legacy schema."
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
                "Cannot roll back CORE-06B backfill: {$divergentJobTitles} company membership(s) store per-company job titles that differ from users.job_title and would be lost."
            );
        }

        $nonActiveCandidates = DB::table('candidate_profiles')
            ->where('status', '!=', 'active')
            ->count();

        if ($nonActiveCandidates > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B backfill: {$nonActiveCandidates} non-active CandidateProfile record(s) cannot be represented in the legacy schema without unsuspending them."
            );
        }

        $candidatesWithSummary = DB::table('candidate_profiles')
            ->whereNotNull('summary')
            ->count();

        if ($candidatesWithSummary > 0) {
            throw new RuntimeException(
                "Cannot roll back CORE-06B backfill: {$candidatesWithSummary} CandidateProfile record(s) contain summary data that would be lost in the legacy schema."
            );
        }

        if (DB::table('candidate_profiles')->exists()) {
            $candidateRoleExists = DB::table('roles')
                ->where('guard_name', 'web')
                ->where('name', RoleName::Candidate->value)
                ->exists();

            if (! $candidateRoleExists) {
                throw new RuntimeException(
                    'Cannot roll back CORE-06B backfill: candidate role is missing from the roles table while candidate_profiles rows exist.'
                );
            }
        }
    }
};
