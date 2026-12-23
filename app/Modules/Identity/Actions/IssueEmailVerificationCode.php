<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\EmailVerificationToken;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Repositories\EmailVerificationTokenRepositoryInterface;
use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Mail\EmailVerificationCodeMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Issues a fresh email-verification code and signed verification link for a
 * user: generates the code, stores only its SHA-256 hash, binds a temporary
 * signed link to the stored token row, and emails both.
 *
 * Shared by the post-registration listeners (Employer & Candidate),
 * User::sendEmailVerificationNotification(), and resend endpoints so the
 * "only the newest verification issuance works" rule lives in one place.
 */
final class IssueEmailVerificationCode
{
    /** How long a freshly issued code and signed link stay valid. */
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
        $expiresAt = now()->addMinutes(self::EXPIRY_MINUTES);

        // Two writes as one unit: kill any previous usable code/link, then store
        // the new one — so we never end up with the old token gone and the new
        // one un-created. Mail is sent AFTER the commit: never hold a DB
        // transaction open across a network call, and never email for a write
        // that rolled back.
        /** @var EmailVerificationToken $tokenRecord */
        $tokenRecord = DB::transaction(function () use ($user, $hash, $expiresAt): EmailVerificationToken {
            $this->tokens->invalidateUsableForUser($user);

            return $this->tokens->create($user, $hash, $expiresAt);
        });

        // Sign the relative path and prefix with config('app.url') so the
        // verification link always points at the Laravel application URL and
        // validates reliably behind TLS-terminating reverse proxies (Render).
        $signedPath = URL::temporarySignedRoute(
            'verification.verify',
            $expiresAt,
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
                'token' => $tokenRecord->getKey(),
            ],
            absolute: false,
        );

        $verificationUrl = rtrim((string) config('app.url'), '/').$signedPath;

        $this->sender->send(
            $user,
            new EmailVerificationCodeMail($code, self::EXPIRY_MINUTES, $verificationUrl),
        );
    }
}
