<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;

/**
 * Authorisation for user records (self-access, candidate isolation, and
 * company team administration with Founder protection).
 *
 * Super Admins bypass policy checks via Gate::before in IdentityServiceProvider.
 *
 * Ordinary profile updates (`update`) are strictly self-scoped; security-sensitive
 * attributes (`company_id`, `email_verified_at`, `oauth_provider*`) are excluded
 * from User::$fillable and roles/permissions live on separate Spatie pivots, so
 * self-updates can never escalate privileges or switch tenants.
 */
final class UserPolicy
{
    /**
     * A user (including a Candidate with company_id = null) may always view
     * their own record. Company members with `team.view` may view colleagues
     * in the same company, never Candidates or Super Admins.
     */
    public function view(User $actor, User $target): bool
    {
        if ($actor->getKey() === $target->getKey()) {
            return true;
        }

        return $this->inSameCompanyTeam($actor, $target)
            && $actor->checkPermissionTo(Permission::TeamView->value);
    }

    /**
     * Ordinary profile updates are strictly self-scoped.
     */
    public function update(User $actor, User $target): bool
    {
        return $actor->getKey() === $target->getKey();
    }

    /**
     * Assigning or changing a company colleague's role.
     *
     * Safeguards:
     * - Same company only; never applies to Candidates or Super Admins.
     * - Requires `team.roles.assign`.
     * - Founder protection: non-owners (e.g. Administrator) may never modify
     *   a CompanyOwner or assign CompanyOwner / Administrator / SuperAdmin.
     * - Last-owner protection: the final CompanyOwner of a company cannot be
     *   demoted to a non-owner role.
     */
    public function assignRole(User $actor, User $target, ?RoleName $newRole = null): bool
    {
        if (! $this->inSameCompanyTeam($actor, $target)) {
            return false;
        }

        if (! $actor->checkPermissionTo(Permission::TeamRolesAssign->value)) {
            return false;
        }

        if ($newRole === RoleName::SuperAdmin || $newRole === RoleName::Candidate) {
            return false;
        }

        if ($target->isCompanyOwner()) {
            if (! $actor->isCompanyOwner()) {
                return false;
            }

            if ($newRole !== null && $newRole !== RoleName::CompanyOwner && $this->isLastCompanyOwner($target)) {
                return false;
            }
        }

        if ($newRole === RoleName::CompanyOwner) {
            return $actor->isCompanyOwner()
                && $actor->checkPermissionTo(Permission::CompanyOwnershipTransfer->value);
        }

        if ($newRole === RoleName::Administrator) {
            return $actor->isCompanyOwner()
                && $actor->checkPermissionTo(Permission::TeamInviteAdministrator->value);
        }

        if ($newRole !== null && ! $actor->isCompanyOwner()) {
            return in_array($newRole, RoleName::assignableByNonOwner(), true);
        }

        return true;
    }

    /**
     * Removing a member from a company.
     *
     * Founder protection: non-owners cannot remove a CompanyOwner, and the last
     * remaining CompanyOwner of a company cannot be removed.
     */
    public function removeMember(User $actor, User $target): bool
    {
        if (! $this->inSameCompanyTeam($actor, $target)) {
            return false;
        }

        if (! $actor->checkPermissionTo(Permission::TeamMembersRemove->value)) {
            return false;
        }

        if ($target->isCompanyOwner()) {
            if (! $actor->isCompanyOwner()) {
                return false;
            }

            if ($this->isLastCompanyOwner($target)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Triggering an administrative password reset for a company member.
     *
     * Founder protection: non-owners cannot reset a CompanyOwner's password.
     */
    public function resetMemberPassword(User $actor, User $target): bool
    {
        if (! $this->inSameCompanyTeam($actor, $target)) {
            return false;
        }

        if (! $actor->checkPermissionTo(Permission::AccountResetPassword->value)) {
            return false;
        }

        if ($target->isCompanyOwner() && ! $actor->isCompanyOwner()) {
            return false;
        }

        return true;
    }

    private function inSameCompanyTeam(User $actor, User $target): bool
    {
        if ($actor->isCandidate() || $target->isCandidate() || $target->isSuperAdmin()) {
            return false;
        }

        return $actor->company_id !== null
            && $target->company_id !== null
            && $actor->company_id === $target->company_id;
    }

    private function isLastCompanyOwner(User $owner): bool
    {
        if ($owner->company_id === null) {
            return true;
        }

        return User::query()
            ->forCompany($owner->company_id)
            ->whereHas('roles', static fn ($query) => $query->where('name', RoleName::CompanyOwner->value))
            ->count() <= 1;
    }
}
