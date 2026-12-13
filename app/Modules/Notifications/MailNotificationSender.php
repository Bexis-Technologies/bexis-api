<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Modules\Notifications\Contracts\NotificationSender;
use App\Modules\Notifications\Contracts\Recipient;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Laravel Mail implementation of NotificationSender.
 *
 * Sends synchronously. When a queue worker exists, add a queued implementation
 * (or make the mailables queueable) and swap the binding in
 * NotificationsServiceProvider; callers do not change.
 */
final class MailNotificationSender implements NotificationSender
{
    public function send(Recipient $recipient, Mailable $mailable): void
    {
        Mail::to($recipient->notificationEmail(), $recipient->notificationName())
            ->send($mailable);
    }
}
