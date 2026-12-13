<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\EmailAlreadyVerifiedException;

/**
 * Resends a verification code on demand (the "Resend code" button).
 *
 * The 60-second cooldown is enforced by the route's throttle middleware, so the
 * only rule that lives here is: never resend to someone already verified. The
 * code generation itself is delegated to IssueEmailVerificationCode — the same
 * action registration uses — so "how a code is issued" stays in one place.
 */
final class ResendEmailVerificationCode
{
    public function __construct(
        private readonly IssueEmailVerificationCode $issueCode,
    ) {}

    public function execute(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            throw new EmailAlreadyVerifiedException;
        }

        $this->issueCode->execute($user);
    }
}
