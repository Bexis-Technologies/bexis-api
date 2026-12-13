<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Actions;

use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Mail\WaitlistConfirmationMail;
use App\Modules\Waitlist\Data\JoinWaitlistData;
use App\Modules\Waitlist\Models\WaitlistEntry;
use App\Modules\Waitlist\Repositories\WaitlistRepositoryInterface;

/**
 * Adds someone to the waitlist and sends a one-time confirmation email.
 *
 * Idempotent by design: submitting an email that's already on the list is not
 * an error — we just return the existing entry and send NOTHING (no duplicate
 * row, no repeat "welcome" email). A waitlist signup isn't a secret, so unlike
 * the password flows there's no enumeration concern here.
 */
final class JoinWaitlist
{
    public function __construct(
        private readonly WaitlistRepositoryInterface $waitlist,
        private readonly NotificationSender $sender,
    ) {}

    public function execute(JoinWaitlistData $data): WaitlistEntry
    {
        // Already on the list? Return it untouched — no second row, no second email.
        $existing = $this->waitlist->findByEmail($data->email);

        if ($existing !== null) {
            return $existing;
        }

        $entry = $this->waitlist->create(
            type: $data->type,
            name: $data->name,
            email: $data->email,
            company: $data->company,
        );

        // Mail is sent AFTER the row exists — same rule as the reset flow: never
        // email about a write that hasn't committed. Mailjet is the transport,
        // but this code doesn't care which mailer is configured.
        $this->sender->send($entry, new WaitlistConfirmationMail($entry));

        // Stamp when the confirmation went out, so we have a record and could
        // later tell "joined" from "joined + emailed" if a send ever fails.
        $entry->forceFill(['confirmation_sent_at' => now()])->save();

        return $entry;
    }
}
