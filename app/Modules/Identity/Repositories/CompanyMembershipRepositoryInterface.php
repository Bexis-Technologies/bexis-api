<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;

/**
 * Persistence contract for company memberships (`company_memberships`).
 */
interface CompanyMembershipRepositoryInterface
{
    public function create(
        User $user,
        Company $company,
        RoleName $role,
        ?string $jobTitle = null,
        ?User $invitedBy = null,
        MembershipStatus $status = MembershipStatus::Active,
    ): CompanyMembership;

    public function findForUserAndCompany(User $user, Company|int $company): ?CompanyMembership;

    public function findActiveForUserAndCompany(User $user, Company|int $company): ?CompanyMembership;

    public function countActiveOwners(Company|int $company): int;

    /**
     * Atomically updates an active membership's company role under a company
     * row lock, rejecting non-company roles and preserving at least one active
     * CompanyOwner regardless of actor (including SuperAdmin).
     */
    public function changeRole(CompanyMembership $membership, RoleName $newRole): CompanyMembership;

    /**
     * Atomically suspends an active membership under a company row lock while
     * preserving at least one active CompanyOwner regardless of actor.
     */
    public function suspend(CompanyMembership $membership): CompanyMembership;

    /**
     * Atomically removes an active membership under a company row lock while
     * preserving at least one active CompanyOwner regardless of actor.
     */
    public function remove(CompanyMembership $membership): CompanyMembership;
}
