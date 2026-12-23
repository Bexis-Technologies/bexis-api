<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Identity\Models\EmailVerificationToken;
use App\Modules\Identity\Models\User;
use DateTimeInterface;

/**
 * Eloquent-backed implementation of the email-verification token contract.
 */
final class EloquentEmailVerificationTokenRepository implements EmailVerificationTokenRepositoryInterface
{
    public function create(User $user, string $tokenHash, DateTimeInterface $expiresAt): EmailVerificationToken
    {
        // Creating through the hasMany sets user_id via the relationship, not
        // mass assignment (user_id is intentionally not fillable on the model).
        return $user->emailVerificationTokens()->create([
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);
    }

    public function invalidateUsableForUser(User $user): void
    {
        // scopeUsable = unconsumed AND unexpired. A single UPDATE scoped to this
        // user's tokens (the relation already constrains user_id) — no model
        // hydration, and it bypasses fillable because it is a query-builder
        // update, not a mass-assign.
        $user->emailVerificationTokens()
            ->usable()
            ->update(['consumed_at' => now()]);
    }

    public function findUsableByHashForUser(User $user, string $tokenHash): ?EmailVerificationToken
    {
        // Scoped to this user's tokens (the relation constrains user_id), then
        // narrowed to a usable row whose hash matches. first() yields null when
        // nothing qualifies - wrong code, already consumed, or expired.
        return $user->emailVerificationTokens()
            ->usable()
            ->where('token_hash', $tokenHash)
            ->first();
    }

    public function findCurrentUsableForUser(User $user, bool $lockForUpdate = false): ?EmailVerificationToken
    {
        $query = $user->emailVerificationTokens()
            ->usable()
            ->latest('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function findUsableByIdForUser(User $user, int $tokenId): ?EmailVerificationToken
    {
        return $user->emailVerificationTokens()
            ->usable()
            ->whereKey($tokenId)
            ->first();
    }

    public function consumeUsable(User $user, EmailVerificationToken $token): bool
    {
        $updated = $user->emailVerificationTokens()
            ->whereKey($token->getKey())
            ->usable()
            ->update(['consumed_at' => now()]);

        return $updated === 1;
    }

    public function consumeUsableByIdForUser(User $user, int $tokenId): bool
    {
        $token = $user->emailVerificationTokens()
            ->usable()
            ->whereKey($tokenId)
            ->lockForUpdate()
            ->first();

        if ($token === null) {
            return false;
        }

        $updated = $user->emailVerificationTokens()
            ->whereKey($token->getKey())
            ->usable()
            ->update(['consumed_at' => now()]);

        return $updated === 1;
    }

    public function incrementAttempts(EmailVerificationToken $token): void
    {
        $token->newQuery()->whereKey($token->getKey())->increment('attempts');
    }
}
