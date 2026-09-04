<?php

declare(strict_types=1);

namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\EmailVerificationToken;
use App\Domain\Identity\Models\User;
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
}
