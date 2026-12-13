<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Identity\Models\PasswordResetToken;
use App\Modules\Identity\Models\User;
use DateTimeInterface;

/**
 * Persistence contract for password-reset tokens.
 *
 * The same three operations as the email-verification contract — issue, kill the
 * old, find a usable one — because the token mechanics are identical. What
 * differs in this flow lives above the repository: the token is delivered as a
 * link, and the caller is unauthenticated (so we reach the user via email, not a
 * bearer token).
 */
interface PasswordResetTokenRepositoryInterface
{
    public function create(User $user, string $tokenHash, DateTimeInterface $expiresAt): PasswordResetToken;

    public function invalidateUsableForUser(User $user): void;

    public function findUsableByHashForUser(User $user, string $tokenHash): ?PasswordResetToken;
}
