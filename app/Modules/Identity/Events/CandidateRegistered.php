<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Announces that a self-service Candidate user was successfully registered.
 *
 * Dispatched by RegisterCandidateAction AFTER the transaction commits so
 * listeners (e.g. email verification) never run for a rolled-back signup.
 */
final class CandidateRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
    ) {}
}
