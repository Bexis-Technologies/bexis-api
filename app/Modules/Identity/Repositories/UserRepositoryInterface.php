<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\User;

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

    /**
     * Create a company-less Candidate user (`company_id = null`).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createCandidate(array $attributes): User;

    /**
     * Find a user by email address, or null if none exists.
     *
     * Used by the password-reset flow, which starts from an email address and
     * must treat "no such user" as an ordinary, silent outcome — never an error
     * that would reveal whether the address is registered.
     */
    public function findByEmail(string $email): ?User;
}
