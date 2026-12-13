<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

/**
 * Anything that can receive a transactional email.
 *
 * Deliberately not tied to an authenticated user: waitlist signups are emailed
 * too, and future recipients (invitees) may not have an account yet. Models
 * opt in by implementing this contract, so the sender never assumes an email
 * column or a User instance.
 */
interface Recipient
{
    public function notificationEmail(): string;

    public function notificationName(): ?string;
}
