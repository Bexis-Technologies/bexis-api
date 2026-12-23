<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\User;

/**
 * Strictly self-scoped authorisation for independent CandidateProfile records.
 *
 * Employers (including CompanyOwner, Administrator, or HR Manager of a company
 * where this user is also staff) are NEVER authorized to read or modify an
 * employee's private CandidateProfile. Employers may only access information
 * explicitly submitted through a job application to their company.
 */
final class CandidateProfilePolicy
{
    public function view(User $actor, CandidateProfile $profile): bool
    {
        return $actor->getKey() === $profile->user_id;
    }

    public function update(User $actor, CandidateProfile $profile): bool
    {
        return $actor->getKey() === $profile->user_id && $profile->isActive();
    }
}
