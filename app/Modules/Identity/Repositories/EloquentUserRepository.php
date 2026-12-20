<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Str;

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

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createCandidate(array $attributes): User
    {
        // `company_id` is excluded from User::$fillable, so creating directly
        // guarantees candidate accounts always persist with company_id = null.
        return User::query()->create($attributes);
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim($email))])
            ->first();
    }
}
