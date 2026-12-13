<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

use Illuminate\Mail\Mailable;

/**
 * Sends a mailable to a recipient.
 *
 * Actions depend on this contract rather than the Mail facade so the transport
 * (and a future queue implementation) can change without touching domain
 * actions. Notifications are sent synchronously today because deployment has
 * no queue worker; the contract is the seam where a queued implementation can
 * be introduced later.
 */
interface NotificationSender
{
    public function send(Recipient $recipient, Mailable $mailable): void;
}
