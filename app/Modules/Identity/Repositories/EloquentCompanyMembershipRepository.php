<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use DomainException;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

/**
 * Eloquent-backed persistence for company memberships.
 *
 * Enforces core domain invariants transactionally with row locking so neither
 * concurrent mutations nor SuperAdmin policy bypasses can assign non-company
 * roles or leave a company without an active CompanyOwner.
 */
final class EloquentCompanyMembershipRepository implements CompanyMembershipRepositoryInterface
{
    public function create(
        User $user,
        Company $company,
        RoleName $role,
        ?string $jobTitle = null,
        ?User $invitedBy = null,
        MembershipStatus $status = MembershipStatus::Active,
    ): CompanyMembership {
        $this->assertCompanyRole($role);

        $roleModel = Role::findOrCreate($role->value, 'web');

        $membership = new CompanyMembership;
        $membership->forceFill([
            'user_id' => $user->getKey(),
            'company_id' => $company->getKey(),
            'role_id' => $roleModel->getKey(),
            'status' => $status,
            'job_title' => $jobTitle,
            'invited_by' => $invitedBy?->getKey(),
            'joined_at' => $status === MembershipStatus::Active ? now() : null,
            'suspended_at' => $status === MembershipStatus::Suspended ? now() : null,
            'removed_at' => $status === MembershipStatus::Removed ? now() : null,
        ])->save();

        return $membership->load(['role', 'company']);
    }

    public function findForUserAndCompany(User $user, Company|int $company): ?CompanyMembership
    {
        return CompanyMembership::query()
            ->with(['role', 'company'])
            ->forUser($user)
            ->forCompany($company)
            ->first();
    }

    public function findActiveForUserAndCompany(User $user, Company|int $company): ?CompanyMembership
    {
        return CompanyMembership::query()
            ->with(['role', 'company'])
            ->forUser($user)
            ->forCompany($company)
            ->active()
            ->first();
    }

    public function countActiveOwners(Company|int $company): int
    {
        return CompanyMembership::query()
            ->forCompany($company)
            ->active()
            ->whereHas('role', static fn ($query) => $query->where('name', RoleName::CompanyOwner->value))
            ->count();
    }

    public function changeRole(CompanyMembership $membership, RoleName $newRole): CompanyMembership
    {
        $this->assertCompanyRole($newRole);

        $newRoleModel = Role::findOrCreate($newRole->value, 'web');

        return CompanyMembership::runLockedOwnerMutation(
            (int) $membership->company_id,
            function () use ($membership, $newRole, $newRoleModel): CompanyMembership {
                $locked = $this->lockMembership($membership);

                if (! $locked->isActive()) {
                    throw new DomainException('Only active company memberships can have their role changed.');
                }

                if ($locked->isCompanyOwner() && $newRole !== RoleName::CompanyOwner) {
                    $this->assertAnotherActiveOwnerExists($locked);
                }

                $locked->forceFill([
                    'role_id' => $newRoleModel->getKey(),
                ])->save();

                return $locked->fresh(['role', 'company', 'user']) ?? $locked;
            },
        );
    }

    public function suspend(CompanyMembership $membership): CompanyMembership
    {
        return CompanyMembership::runLockedOwnerMutation(
            (int) $membership->company_id,
            function () use ($membership): CompanyMembership {
                $locked = $this->lockMembership($membership);

                if (! $locked->isActive()) {
                    throw new DomainException('Only active company memberships can be suspended.');
                }

                if ($locked->isCompanyOwner()) {
                    $this->assertAnotherActiveOwnerExists($locked);
                }

                $locked->forceFill([
                    'status' => MembershipStatus::Suspended,
                    'suspended_at' => now(),
                ])->save();

                return $locked->fresh(['role', 'company', 'user']) ?? $locked;
            },
        );
    }

    public function remove(CompanyMembership $membership): CompanyMembership
    {
        return CompanyMembership::runLockedOwnerMutation(
            (int) $membership->company_id,
            function () use ($membership): CompanyMembership {
                $locked = $this->lockMembership($membership);

                if (! $locked->isActive()) {
                    throw new DomainException('Only active company memberships can be removed.');
                }

                if ($locked->isCompanyOwner()) {
                    $this->assertAnotherActiveOwnerExists($locked);
                }

                $locked->forceFill([
                    'status' => MembershipStatus::Removed,
                    'removed_at' => now(),
                ])->save();

                return $locked->fresh(['role', 'company', 'user']) ?? $locked;
            },
        );
    }

    private function assertCompanyRole(RoleName $role): void
    {
        if (! $role->isCompanyRole()) {
            throw new InvalidArgumentException("Role [{$role->value}] is not a valid company staff role.");
        }
    }

    /**
     * Locks and reloads the target membership inside the active company-locked
     * transaction opened by `CompanyMembership::runLockedOwnerMutation()`.
     */
    private function lockMembership(CompanyMembership $membership): CompanyMembership
    {
        return CompanyMembership::query()
            ->with(['role', 'company'])
            ->whereKey($membership->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Locks and counts remaining active CompanyOwner rows using a non-aggregate
     * `SELECT id ... ORDER BY id FOR UPDATE` query, which is portable across
     * PostgreSQL (where `SELECT count(*) ... FOR UPDATE` is illegal), MySQL,
     * and SQLite.
     */
    private function assertAnotherActiveOwnerExists(CompanyMembership $ownerMembership): void
    {
        $ownerRoleId = Role::query()
            ->where('name', RoleName::CompanyOwner->value)
            ->where('guard_name', 'web')
            ->value('id');

        if ($ownerRoleId === null) {
            throw new DomainException('A company must retain at least one active company owner.');
        }

        $otherActiveOwnerIds = CompanyMembership::query()
            ->select('id')
            ->forCompany($ownerMembership->company_id)
            ->active()
            ->where('role_id', (int) $ownerRoleId)
            ->where('id', '!=', $ownerMembership->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($otherActiveOwnerIds->count() < 1) {
            throw new DomainException('A company must retain at least one active company owner.');
        }
    }
}
