<?php

declare(strict_types=1);

namespace App\Domain\Company\Events;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Announces that a company and its first owner were successfully registered.
 *
 * Carries only the owner — the single fact a listener needs. Dispatched by
 * RegisterCompanyAction AFTER the transaction commits, so every listener may
 * assume the user is durably persisted.
 */
final class CompanyRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
    ) {}
}
