<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\RegisterCandidateData;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Events\CandidateRegistered;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;

/**
 * Registers a self-service Candidate user with no company association.
 *
 * Creating the user row and attaching the `candidate` role run inside a single
 * transaction so a candidate account is never persisted without its role.
 */
final class RegisterCandidateAction
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
    ) {}

    public function execute(RegisterCandidateData $data): User
    {
        $candidate = DB::transaction(function () use ($data): User {
            $candidate = $this->users->createCandidate([
                'name' => $data->name,
                'email' => $data->email,
                'password' => $data->password,
            ]);

            // Privilege is always assigned by the server, never taken from input.
            $candidate->assignRole(RoleName::Candidate->value);

            return $candidate;
        });

        CandidateRegistered::dispatch($candidate);

        return $candidate;
    }
}
