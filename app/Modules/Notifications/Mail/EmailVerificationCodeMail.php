<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The email carrying a 6-digit verification code and an optional signed
 * verification link pointing to the Laravel application.
 *
 * The raw code, its lifetime, and the signed URL are exposed as public
 * properties, which Laravel automatically makes available to the Blade view.
 * Nothing here touches the database — IssueEmailVerificationCode already
 * stored the hash.
 */
final class EmailVerificationCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly int $expiresInMinutes,
        public readonly ?string $verificationUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Bexis verification code',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.verify-code',
        );
    }
}
