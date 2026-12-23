<?php

declare(strict_types=1);

namespace App\Modules\Company\Actions;

use App\Modules\Company\Data\RegisterCompanyData;
use App\Modules\Company\Data\RegisteredCompany;
use App\Modules\Company\Events\CompanyRegistered;
use App\Modules\Company\Repositories\CompanyRepositoryInterface;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Repositories\CompanyMembershipRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registers a new company and its first owner in a single transaction.
 *
 * Creates the Company, the User identity, and an active `CompanyMembership`
 * with the canonical `company_owner` role (`role_id` FK), plus an optional
 * Sanctum API token. Does NOT automatically create a CandidateProfile.
 */
final class RegisterCompanyAction
{
    public function __construct(
        private readonly CompanyRepositoryInterface $companies,
        private readonly UserRepositoryInterface $users,
        private readonly CompanyMembershipRepositoryInterface $memberships,
    ) {}

    public function execute(RegisterCompanyData $data, bool $issueApiToken = true): RegisteredCompany
    {
        $registered = DB::transaction(function () use ($data, $issueApiToken): RegisteredCompany {
            $slug = $this->generateUniqueSlug($data->companyName);

            $company = $this->companies->create([
                'name' => $data->companyName,
                'slug' => $slug,
                'industry' => $data->industry,
                'size' => $data->size,
                'country' => $data->country,
            ]);

            $owner = $this->users->create([
                'name' => $data->name,
                'email' => $data->email,
                'password' => $data->password,
                'job_title' => $data->jobTitle,
            ]);

            // Privilege is assigned by the server via CompanyMembership (role_id FK),
            // never taken from request input and never stored as a global User role.
            $this->memberships->create(
                user: $owner,
                company: $company,
                role: RoleName::CompanyOwner,
                jobTitle: $data->jobTitle,
            );

            $token = $issueApiToken ? $owner->createToken('api')->plainTextToken : '';

            return new RegisteredCompany(
                company: $company,
                owner: $owner,
                token: $token,
            );
        });

        // The transaction has committed — the company and owner are durably
        // saved. Only now do we announce it, so the verification email can never
        // be sent for a registration that rolled back. The listener runs
        // synchronously and issues the owner's first verification code.
        CompanyRegistered::dispatch($registered->owner);

        return $registered;
    }

    /**
     * Build a URL-safe, collision-free slug from the company name, appending a
     * numeric suffix on collision (technova, technova-2, technova-3, ...).
     */
    private function generateUniqueSlug(string $companyName): string
    {
        $base = Str::slug($companyName);
        $slug = $base;
        $suffix = 2;

        while ($this->companies->existsBySlug($slug)) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
