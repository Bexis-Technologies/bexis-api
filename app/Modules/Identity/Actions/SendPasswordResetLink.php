<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Repositories\PasswordResetTokenRepositoryInterface;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Mail\PasswordResetLinkMail;
use Illuminate\Support\Facades\DB;

/**
 * Issues a password-reset link for an email address: generates a high-entropy
 * token, stores only its SHA-256 hash, and emails the raw token as a link.
 *
 * Enumeration-safe: if no user owns the email, it silently does nothing. The
 * controller returns the same generic response either way, so this endpoint can
 * never be used to learn whether an address is registered.
 *
 * The sibling of IssueEmailVerificationCode — same issue-hash-store-mail shape,
 * but the token is high-entropy (a link, not a 6-digit code) and the starting
 * point is an email address rather than an already-authenticated user.
 */
final class SendPasswordResetLink
{
    /**
     * How long a freshly issued reset link stays valid. Longer than the email
     * OTP's 15 minutes — people act on an emailed link less urgently.
     */
    public const int EXPIRY_MINUTES = 60;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly PasswordResetTokenRepositoryInterface $tokens,
        private readonly NotificationSender $sender,
    ) {}

    public function execute(string $email): void
    {
        $user = $this->users->findByEmail($email);

        // No account for this email → do nothing, silently. This is NOT an error:
        // surfacing it would tell the caller whether the address is registered.
        if ($user === null) {
            return;
        }

        // 32 random bytes → 64 hex chars, ~256 bits of entropy. random_bytes()
        // is a CSPRNG; this token cannot be guessed or brute-forced.
        $token = bin2hex(random_bytes(32));

        // Only the hash is persisted; the raw token lives solely in the email link.
        $hash = hash('sha256', $token);

        $broker = (string) config('auth.defaults.passwords', 'users');
        $expiresInMinutes = max(1, (int) config("auth.passwords.{$broker}.expire", self::EXPIRY_MINUTES));

        // Invalidate any earlier usable link, then store the new one, as one
        // unit — so only the newest link works. Mail is sent AFTER the commit:
        // never hold a DB transaction open across a network call, and never
        // email for a write that rolled back.
        DB::transaction(function () use ($user, $hash, $expiresInMinutes): void {
            $this->tokens->invalidateUsableForUser($user);
            $this->tokens->create($user, $hash, now()->addMinutes($expiresInMinutes));
        });

        $this->sender->send($user, new PasswordResetLinkMail($token, $user->email, $expiresInMinutes));
    }
}
