<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Company\Events\CompanyRegistered;
use App\Domain\Identity\Actions\IssueEmailVerificationCode;

/**
 * When a company is registered, issue the owner's first email-verification code.
 *
 * The listener owns no logic of its own: it forwards the user to the shared
 * action. That keeps "how a code is issued" in exactly one place — reused by
 * the resend endpoint too.
 */
final class SendEmailVerificationCode
{
    public function __construct(
        private readonly IssueEmailVerificationCode $issueCode,
    ) {}

    public function handle(CompanyRegistered $event): void
    {
        $this->issueCode->execute($event->user);
    }
}
