<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use App\Modules\Waitlist\Enums\WaitlistType;
use App\Modules\Waitlist\Models\WaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The "you're on the waitlist" confirmation.
 *
 * Carries the entry so the view can greet the person by name and tailor the copy
 * to who they are (job seeker vs employer). Pure content — the transport
 * (Mailjet, over SMTP) is a config concern this class knows nothing about.
 */
final class WaitlistConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly WaitlistEntry $entry,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You're on the Bexis waitlist");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.waitlist-confirmation',
            with: [
                'name' => $this->entry->name,
                'isEmployer' => $this->entry->type === WaitlistType::Employer,
            ],
        );
    }
}
