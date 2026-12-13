<?php

declare(strict_types=1);

namespace App\Modules\Company\Providers;

use App\Modules\Company\Models\Company;
use App\Modules\Company\Policies\CompanyPolicy;
use App\Modules\Company\Repositories\CompanyRepositoryInterface;
use App\Modules\Company\Repositories\EloquentCompanyRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Company module: repository bindings and the Company policy.
 *
 * Policies live next to the model they protect (not in app/Policies) so a
 * module owns its authorisation rules. Because Laravel's policy auto-discovery
 * only scans app/Policies, the mapping is registered explicitly here.
 */
final class CompanyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CompanyRepositoryInterface::class, EloquentCompanyRepository::class);
    }

    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
    }
}
