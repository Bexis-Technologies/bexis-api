<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;

/**
 * Authorisation for personal User identity records.
 *
 * Because one User account can hold memberships in multiple companies AND an
 * independent CandidateProfile:
 * - User identity records are strictly self-scoped (`view`, `update`).
 * - Company-level team management (role assignment, suspension, removal) lives
 *   exclusively on `CompanyMembershipPolicy`, scoped to the target company.
 * - Company administrators cannot trigger global password resets on another
 *   user's shared account; password recovery remains strictly owner-controlled
 *   (CORE-03).
 */
final class UserPolicy
{
    public function view(User $actor, User $target): bool
    {
        return $actor->getKey() === $target->getKey();
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->getKey() === $target->getKey();
    }
}
