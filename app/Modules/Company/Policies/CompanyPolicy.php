<?php

declare(strict_types=1);

namespace App\Modules\Company\Policies;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Models\User;

/**
 * Authorisation for a company record.
 *
 * Tenancy & role rule: every ability resolves the actor's active
 * `CompanyMembership` for THIS specific company and evaluates the permission
 * strictly against that membership's canonical `role_id`.
 *
 * - Holding a CandidateProfile never blocks company staff access.
 * - Holding a higher role in Company A never grants permissions in Company B.
 * - Super Admins bypass policy checks via Gate::before in IdentityServiceProvider.
 */
final class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanyView);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanyUpdate);
    }

    public function manageSettings(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanySettings);
    }

    public function viewIntelligence(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanyIntelligenceView);
    }

    public function updateIntelligence(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanyIntelligenceUpdate);
    }

    public function manageBilling(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanyBillingManage);
    }

    public function transferOwnership(User $user, Company $company): bool
    {
        return $this->hasCompanyPermission($user, $company, Permission::CompanyOwnershipTransfer);
    }

    private function hasCompanyPermission(User $user, Company $company, Permission $permission): bool
    {
        $membership = $user->activeMembershipFor($company);

        return $membership !== null && $membership->hasPermission($permission);
    }
}
