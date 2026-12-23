<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\RegisterCandidateData;
use App\Modules\Identity\Events\CandidateRegistered;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\CandidateProfileRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;

/**
 * Registers a self-service Candidate user with an independent CandidateProfile
 * and no company memberships.
 *
 * Creating the user row and attaching the CandidateProfile run inside a single
 * transaction so a candidate registration never commits half-initialized.
 */
final class RegisterCandidateAction
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly CandidateProfileRepositoryInterface $candidateProfiles,
    ) {}

    public function execute(RegisterCandidateData $data): User
    {
        $candidate = DB::transaction(function () use ($data): User {
            $candidate = $this->users->create([
                'name' => $data->name,
                'email' => $data->email,
                'password' => $data->password,
            ]);

            $this->candidateProfiles->createForUser($candidate);

            return $candidate;
        });

        CandidateRegistered::dispatch($candidate);

        return $candidate;
    }
}
