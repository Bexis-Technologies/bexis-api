<?php

declare(strict_types=1);

namespace App\Modules\Company\Policies;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;

/**
 * Authorisation for a company record.
 *
 * Tenancy rule: a user may only see or change the company they belong to
 * (users.company_id). Super Admins bypass this via the Gate::before hook in
 * IdentityServiceProvider, so no special case is needed here.
 *
 * `update` additionally requires a company-level administrative role. This is
 * intentionally the only company policy today; future models (jobs,
 * candidates) should scope by company_id with the BelongsToCompany trait and
 * then rely on this same membership check.
 */
final class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $user->hasAnyRole([
                RoleName::CompanyOwner->value,
                RoleName::Administrator->value,
            ]);
    }

    private function belongsToCompany(User $user, Company $company): bool
    {
        return $user->company_id !== null
            && $user->company_id === $company->getKey();
    }
}
