<?php

declare(strict_types=1);

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\CandidateProfilePolicy;
use App\Modules\Identity\Policies\CompanyMembershipPolicy;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Identity\Repositories\CandidateProfileRepositoryInterface;
use App\Modules\Identity\Repositories\CompanyMembershipRepositoryInterface;
use App\Modules\Identity\Repositories\EloquentCandidateProfileRepository;
use App\Modules\Identity\Repositories\EloquentCompanyMembershipRepository;
use App\Modules\Identity\Repositories\EloquentEmailVerificationTokenRepository;
use App\Modules\Identity\Repositories\EloquentPasswordResetTokenRepository;
use App\Modules\Identity\Repositories\EloquentUserRepository;
use App\Modules\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Modules\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Identity module: persistence bindings and platform-wide gates.
 *
 * `access-admin-panel` is the single ability that decides whether a user may
 * reach internal administration. Filament's own FilamentUser contract still
 * applies, but route-level checks (e.g. the waitlist export) use this gate so
 * the rule is not duplicated.
 */
final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
        $this->app->bind(CompanyMembershipRepositoryInterface::class, EloquentCompanyMembershipRepository::class);
        $this->app->bind(CandidateProfileRepositoryInterface::class, EloquentCandidateProfileRepository::class);
        $this->app->bind(EmailVerificationTokenRepositoryInterface::class, EloquentEmailVerificationTokenRepository::class);
        $this->app->bind(PasswordResetTokenRepositoryInterface::class, EloquentPasswordResetTokenRepository::class);
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(CompanyMembership::class, CompanyMembershipPolicy::class);
        Gate::policy(CandidateProfile::class, CandidateProfilePolicy::class);

        Gate::define(
            'access-admin-panel',
            static fn (User $user): bool => $user->isSuperAdmin(),
        );

        // Bexis staff sit above tenancy: a Super Admin passes every policy.
        // Returning null (not false) lets normal policy checks continue for
        // everyone else.
        Gate::before(
            static fn (?User $user): ?bool => $user?->isSuperAdmin() ? true : null,
        );
    }
}
