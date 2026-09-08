<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Identity\Models\PasswordResetToken;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use DateTimeInterface;

/**
 * Eloquent-backed implementation of the password-reset token contract.
 */
final class EloquentPasswordResetTokenRepository implements PasswordResetTokenRepositoryInterface
{
    public function create(User $user, string $tokenHash, DateTimeInterface $expiresAt): PasswordResetToken
    {
        // Creating through the hasMany sets user_id via the relationship, not
        // mass assignment (user_id is intentionally not fillable on the model).
        return $user->passwordResetTokens()->create([
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);
    }

    public function invalidateUsableForUser(User $user): void
    {
        // A single UPDATE scoped to this user's usable tokens (the relation
        // constrains user_id) — so requesting a fresh link silently invalidates
        // any earlier one. Only the newest link ever works.
        $user->passwordResetTokens()
            ->usable()
            ->update(['consumed_at' => now()]);
    }

    public function findUsableByHashForUser(User $user, string $tokenHash): ?PasswordResetToken
    {
        // Scoped to this user's tokens, then narrowed to a usable row whose hash
        // matches. Null when nothing qualifies — wrong token, already used, or expired.
        return $user->passwordResetTokens()
            ->usable()
            ->where('token_hash', $tokenHash)
            ->first();
    }
}
