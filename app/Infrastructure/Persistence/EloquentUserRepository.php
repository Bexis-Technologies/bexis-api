<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Company\Models\Company;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepositoryInterface;

/**
 * Eloquent-backed implementation of the user persistence contract.
 */
final class EloquentUserRepository implements UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createForCompany(Company $company, array $attributes): User
    {
        // Creating through the hasMany sets company_id via the relationship,
        // not mass assignment. The plaintext `password` in $attributes is
        // hashed by the User model's `password => 'hashed'` cast on save.
        return $company->users()->create($attributes);
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }
}
