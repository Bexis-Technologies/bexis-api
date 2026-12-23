<?php

declare(strict_types=1);

namespace App\Modules\Company\Concerns;

use App\Modules\Company\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as owned by exactly one company.
 *
 * Tenancy in Bexis is column-based (models carry a `company_id`), not a global
 * scope, because Super Admins must be able to read across companies. Use
 * `forCompany()` explicitly in queries and policies:
 *
 *     JobPost::query()->forCompany($membership->company_id)->get();
 *
 * Do not add a global scope: it would silently hide rows from Filament and
 * from platform-level reporting.
 */
trait BelongsToCompany
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Constrain a query to a company, accepting either the model or its key.
     */
    public function scopeForCompany(Builder $query, Company|int $company): Builder
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        return $query->where($query->qualifyColumn('company_id'), $companyId);
    }
}
