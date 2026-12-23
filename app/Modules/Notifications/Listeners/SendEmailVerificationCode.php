<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Company\Events\CompanyRegistered;
use App\Modules\Identity\Actions\IssueEmailVerificationCode;
use App\Modules\Identity\Events\CandidateRegistered;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * When a company or candidate is registered, issue the user's first
 * email-verification code and signed verification link.
 *
 * The account is already committed by the time this runs. A mail-transport
 * failure must therefore never bubble up and turn a successful registration
 * into a 500: we log it and let the user request a new code from the resend
 * endpoint (which deliberately stays loud so transport problems are visible).
 */
final class SendEmailVerificationCode
{
    public function __construct(
        private readonly IssueEmailVerificationCode $issueCode,
    ) {}

    public function handle(CompanyRegistered|CandidateRegistered $event): void
    {
        try {
            $this->issueCode->execute($event->user);
        } catch (Throwable $exception) {
            Log::error('Failed to send the registration verification email.', [
                'user_id' => $event->user->getKey(),
                'exception' => $exception,
            ]);
        }
    }
}
