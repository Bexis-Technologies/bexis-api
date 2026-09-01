<?php

declare(strict_types=1);

namespace App\Domain\Identity\Repositories;

use App\Domain\Company\Models\Company;
use App\Domain\Identity\Models\User;

/**
 * Persistence contract for users.
 *
 * Users are always created inside a tenant, so the parent company is an
 * explicit argument rather than an attribute — see createForCompany().
 */
interface UserRepositoryInterface
{
    /**
     * Create a user belonging to the given company.
     *
     * The company is passed as a model (not a company_id attribute) so the row
     * is created through the relationship: `company_id` is not fillable, and
     * mass-assigning it would be silently dropped, orphaning the user.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForCompany(Company $company, array $attributes): User;
}
