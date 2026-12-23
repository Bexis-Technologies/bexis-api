<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;

/**
 * Authorisation for company-scoped team memberships.
 *
 * Every governance check (Founder protection, Administrator protection,
 * last-owner protection, and role privilege ceilings) is evaluated strictly
 * against the actor's active membership in `$target->company_id`.
 *
 * IMPORTANT (Domain Invariant Boundary): Because `SuperAdmin` bypasses policies
 * via Gate::before in IdentityServiceProvider, business invariants — preserving
 * at least one active CompanyOwner per company and forbidding assigning
 * Candidate/SuperAdmin roles to company memberships — are ALSO enforced
 * transactionally with row locking in `EloquentCompanyMembershipRepository`
 * (`changeRole`, `suspend`, `remove`) and via defense-in-depth model guards on
 * `CompanyMembership`.
 */
final class CompanyMembershipPolicy
{
    public function viewAny(User $actor, Company $company): bool
    {
        return $actor->hasCompanyPermission($company, Permission::TeamView);
    }

    public function view(User $actor, CompanyMembership $target): bool
    {
        if ($actor->getKey() === $target->user_id) {
            return true;
        }

        return $actor->hasCompanyPermission($target->company_id, Permission::TeamView);
    }

    /**
     * Assigning or changing a company member's role within `$target->company_id`.
     *
     * Requires an explicit destination RoleName (fail-closed).
     */
    public function assignRole(User $actor, CompanyMembership $target, RoleName $newRole): bool
    {
        if (! $newRole->isCompanyRole()) {
            return false;
        }

        if (! $target->isActive()) {
            return false;
        }

        $actorMembership = $actor->activeMembershipFor($target->company_id);
        if ($actorMembership === null || ! $actorMembership->hasPermission(Permission::TeamRolesAssign)) {
            return false;
        }

        if ($target->isCompanyOwner()) {
            if (! $actorMembership->isCompanyOwner()) {
                return false;
            }

            if ($newRole !== RoleName::CompanyOwner && $this->isLastActiveCompanyOwner($target)) {
                return false;
            }
        }

        if ($target->isAdministrator() && ! $actorMembership->isCompanyOwner()) {
            return false;
        }

        if ($newRole === RoleName::CompanyOwner) {
            return $actorMembership->isCompanyOwner()
                && $actorMembership->hasPermission(Permission::CompanyOwnershipTransfer);
        }

        if ($newRole === RoleName::Administrator) {
            return $actorMembership->isCompanyOwner()
                && $actorMembership->hasPermission(Permission::TeamInviteAdministrator);
        }

        if (! $actorMembership->isCompanyOwner()) {
            return in_array($newRole, RoleName::assignableByNonOwner(), true);
        }

        return true;
    }

    public function suspend(User $actor, CompanyMembership $target): bool
    {
        return $this->canDeactivateMember($actor, $target);
    }

    public function remove(User $actor, CompanyMembership $target): bool
    {
        return $this->canDeactivateMember($actor, $target);
    }

    private function canDeactivateMember(User $actor, CompanyMembership $target): bool
    {
        if ($actor->getKey() === $target->user_id) {
            return false;
        }

        if (! $target->isActive()) {
            return false;
        }

        $actorMembership = $actor->activeMembershipFor($target->company_id);
        if ($actorMembership === null || ! $actorMembership->hasPermission(Permission::TeamMembersRemove)) {
            return false;
        }

        if ($target->isCompanyOwner()) {
            if (! $actorMembership->isCompanyOwner()) {
                return false;
            }

            if ($this->isLastActiveCompanyOwner($target)) {
                return false;
            }
        }

        if ($target->isAdministrator() && ! $actorMembership->isCompanyOwner()) {
            return false;
        }

        return true;
    }

    private function isLastActiveCompanyOwner(CompanyMembership $ownerMembership): bool
    {
        return CompanyMembership::query()
            ->forCompany($ownerMembership->company_id)
            ->active()
            ->whereHas('role', static fn ($query) => $query->where('name', RoleName::CompanyOwner->value))
            ->count() <= 1;
    }
}
