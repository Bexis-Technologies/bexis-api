<?php

declare(strict_types=1);

namespace App\Modules\Company\Actions;

use App\Modules\Company\Data\RegisterCompanyData;
use App\Modules\Company\Data\RegisteredCompany;
use App\Modules\Company\Events\CompanyRegistered;
use App\Modules\Company\Repositories\CompanyRepositoryInterface;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registers a new company and its first owner in a single transaction.
 *
 * This is the "one transaction" invariant: generate a unique slug, create the
 * company (born `pending`), create the owner through the company relationship,
 * grant it the company_owner role, and mint an API token. If any step throws,
 * the whole thing rolls back — there is never a company without an owner.
 *
 * Authorization is not checked here. Registration is public, and the HTTP layer
 * (the Form Request) is the only place that decides who may call this.
 */
final class RegisterCompanyAction
{
    public function __construct(
        private readonly CompanyRepositoryInterface $companies,
        private readonly UserRepositoryInterface $users,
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

            $owner = $this->users->createForCompany($company, [
                'name' => $data->name,
                'email' => $data->email,
                'password' => $data->password,
                'job_title' => $data->jobTitle,
            ]);

            // Privilege is assigned by the server, never taken from the request.
            $owner->assignRole(RoleName::CompanyOwner->value);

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
