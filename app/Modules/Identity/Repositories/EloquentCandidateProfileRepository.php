<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\User;

/**
 * Eloquent-backed persistence for independent candidate profiles.
 */
final class EloquentCandidateProfileRepository implements CandidateProfileRepositoryInterface
{
    public function createForUser(
        User $user,
        ?string $summary = null,
        CandidateProfileStatus $status = CandidateProfileStatus::Active,
    ): CandidateProfile {
        $profile = new CandidateProfile;
        $profile->forceFill([
            'user_id' => $user->getKey(),
            'status' => $status,
            'summary' => $summary,
        ])->save();

        return $profile;
    }

    public function findForUser(User $user): ?CandidateProfile
    {
        return CandidateProfile::query()
            ->where('user_id', $user->getKey())
            ->first();
    }
}
