<?php

declare(strict_types=1);

namespace App\Modules\Identity\Repositories;

use App\Modules\Identity\Models\EmailVerificationToken;
use App\Modules\Identity\Models\User;
use DateTimeInterface;

/**
 * Persistence contract for email-verification codes.
 *
 * Tokens always belong to a user, so — like the user repository — the owner is
 * an explicit argument and the row is created through the relationship, never by
 * mass-assigning user_id.
 */
interface EmailVerificationTokenRepositoryInterface
{
    /**
     * Store a new verification token for the user.
     *
     * Only the SHA-256 hash is persisted; the raw code lives solely in the
     * email. Created through the hasMany so `user_id` is set structurally.
     */
    public function create(User $user, string $tokenHash, DateTimeInterface $expiresAt): EmailVerificationToken;

    /**
     * Mark every still-usable token for the user as consumed.
     *
     * Called just before issuing a fresh code, so a resend invalidates whatever
     * came before it and only the newest code can be redeemed.
     */
    public function invalidateUsableForUser(User $user): void;

    /**
     * Find the user's single usable token matching this hash, or null.
     *
     * "Usable" = unconsumed AND unexpired. A null result (wrong code, already
     * consumed, or expired) must be reported to the client generically, so that
     * no single failure mode becomes an oracle.
     */
    public function findUsableByHashForUser(User $user, string $tokenHash): ?EmailVerificationToken;

    /**
     * The newest usable token for the user, or null when none is live.
     *
     * Used for attempt accounting: only the current code is attacked, so the
     * cap belongs on that row. When called inside a transaction, set
     * `$lockForUpdate = true` to serialize concurrent verification attempts.
     */
    public function findCurrentUsableForUser(User $user, bool $lockForUpdate = false): ?EmailVerificationToken;

    /**
     * Find a specific usable token row belonging to this user by ID, or null.
     *
     * Used by signed verification links so resending a new code/link or
     * consuming the token immediately invalidates earlier links.
     */
    public function findUsableByIdForUser(User $user, int $tokenId): ?EmailVerificationToken;

    /**
     * Atomically consume a specific usable token row for the user. Returns true
     * only if this call transitioned the row from unconsumed to consumed.
     */
    public function consumeUsable(User $user, EmailVerificationToken $token): bool;

    /**
     * Atomically claim and consume a usable token row by ID for the user.
     * Returns true only when this call consumed the row.
     */
    public function consumeUsableByIdForUser(User $user, int $tokenId): bool;

    /**
     * Record one failed guess against the token row.
     *
     * Incremented through the query builder so `attempts` stays out of the
     * model's fillable list (it is security state, never request input).
     */
    public function incrementAttempts(EmailVerificationToken $token): void;
}
