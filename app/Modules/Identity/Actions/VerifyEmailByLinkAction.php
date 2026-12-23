<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Shared\Exceptions\EmailAlreadyVerifiedException;
use App\Shared\Exceptions\InvalidVerificationCodeException;
use App\Shared\Exceptions\UnauthorizedException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

/**
 * Verifies an authenticated user's email address from a signed verification link.
 *
 * Route middleware (`signed`) has already validated the URL's HMAC signature
 * and expiry. This action enforces the remaining domain invariants:
 *   1. The link's `{id}` and `{hash}` match the authenticated user's key and
 *      current email address (preventing cross-user or stale-email verification).
 *   2. Already-verified accounts cannot replay the link.
 *   3. When a token ID is bound into the signed URL (always true for links
 *      issued by IssueEmailVerificationCode), that exact token must still be
 *      usable — so resending a new verification email or verifying via the
 *      6-digit code immediately invalidates earlier links.
 */
final class VerifyEmailByLinkAction
{
    public function __construct(
        private readonly EmailVerificationTokenRepositoryInterface $tokens,
    ) {}

    public function execute(User $user, string $id, string $hash, ?int $tokenId = null): User
    {
        if ((string) $user->getKey() !== $id || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            throw new UnauthorizedException('verify this email address');
        }

        if ($user->hasVerifiedEmail()) {
            throw new EmailAlreadyVerifiedException;
        }

        if ($tokenId !== null && $this->tokens->findUsableByIdForUser($user, $tokenId) === null) {
            throw new InvalidVerificationCodeException;
        }

        DB::transaction(function () use ($user): void {
            $this->tokens->invalidateUsableForUser($user);
            $user->markEmailAsVerified();
        });

        event(new Verified($user));

        return $user;
    }
}
