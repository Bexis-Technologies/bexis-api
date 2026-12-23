<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

/**
 * Eloquent-backed persistence for company memberships.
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
        if (! $role->isCompanyRole()) {
            throw new InvalidArgumentException("Role [{$role->value}] is not a valid company staff role.");
        }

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
}
