<?php

declare(strict_types=1);

namespace App\Modules\Company\Repositories;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Models\Company;

/**
 * Eloquent-backed implementation of the Company persistence contract. This is
 * the only place Company queries for the create/slug path are written.
 */
final class EloquentCompanyRepository implements CompanyRepositoryInterface
{
    public function existsBySlug(string $slug): bool
    {
        return Company::query()->where('slug', $slug)->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Company
    {
        $company = new Company($attributes);

        // `status` is deliberately not fillable, so no caller can inject it.
        // We stamp the one valid initial state here — this also populates the
        // in-memory instance, so the caller sees `pending` without a refresh.
        // (The column also defaults to 'pending' at the database level.)
        $company->status = CompanyStatus::Pending;
        $company->save();

        return $company;
    }
}
