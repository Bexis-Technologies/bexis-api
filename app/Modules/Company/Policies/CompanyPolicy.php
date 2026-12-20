<?php

declare(strict_types=1);

namespace App\Modules\Company\Policies;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Models\User;

/**
 * Authorisation for a company record.
 *
 * Tenancy rule: a user may only act on the company they belong to
 * (users.company_id) and must never be a Candidate. Super Admins bypass this
 * via the Gate::before hook in IdentityServiceProvider, so no special case is
 * needed here.
 *
 * Every ability enforces BOTH company membership AND the corresponding Spatie
 * permission from RoleName::permissions(), keeping RoleName + Permission as
 * the single source of truth instead of duplicating role arrays.
 */
final class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanyView->value);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanyUpdate->value);
    }

    public function manageSettings(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanySettings->value);
    }

    public function viewIntelligence(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanyIntelligenceView->value);
    }

    public function updateIntelligence(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanyIntelligenceUpdate->value);
    }

    public function manageBilling(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanyBillingManage->value);
    }

    public function transferOwnership(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->checkPermissionTo(Permission::CompanyOwnershipTransfer->value);
    }

    private function belongsToCompany(User $user, Company $company): bool
    {
        return ! $user->isCandidate()
            && $user->company_id !== null
            && $user->company_id === $company->getKey();
    }
}
