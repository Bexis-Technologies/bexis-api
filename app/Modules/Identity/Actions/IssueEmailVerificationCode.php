<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use Illuminate\Support\Facades\DB;

/**
 * Issues a fresh email-verification code for a user: generates the code, stores
 * only its SHA-256 hash, and emails the raw value.
 *
 * Shared by two callers — the post-registration listener and the public
 * /email/resend endpoint — so the "only the newest code works" rule lives in
 * exactly one place.
 */
final class IssueEmailVerificationCode
{
    /** How long a freshly issued code stays valid. */
    public const int EXPIRY_MINUTES = 15;

    public function __construct(
        private readonly EmailVerificationTokenRepositoryInterface $tokens,
        private readonly NotificationSender $sender,
    ) {}

    public function execute(User $user): void
    {
        // A cryptographically secure 6-digit code, zero-padded so it is always
        // six characters ("007321"). random_int() is a CSPRNG — never rand()
        // or mt_rand(), which are predictable.
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        // Only the hash is persisted; the raw code lives solely in the email.
        // SHA-256 (not bcrypt) because we must look tokens up BY hash on verify,
        // so it has to be deterministic and indexable.
        $hash = hash('sha256', $code);

        // Two writes as one unit: kill any previous usable code, then store the
        // new one — so we never end up with the old code gone and the new one
        // un-created. Mail is sent AFTER the commit: never hold a DB transaction
        // open across a network call, and never email for a write that rolled back.
        DB::transaction(function () use ($user, $hash): void {
            $this->tokens->invalidateUsableForUser($user);
            $this->tokens->create($user, $hash, now()->addMinutes(self::EXPIRY_MINUTES));
        });

        $this->sender->send($user, new EmailVerificationCodeMail($code, self::EXPIRY_MINUTES));
    }
}
