<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\User;

/**
 * Persistence contract for independent candidate profiles.
 */
interface CandidateProfileRepositoryInterface
{
    public function createForUser(
        User $user,
        ?string $summary = null,
        CandidateProfileStatus $status = CandidateProfileStatus::Active,
    ): CandidateProfile;

    public function findForUser(User $user): ?CandidateProfile;
}
