<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The "reset your password" email.
 *
 * Carries the RAW token and the user's email so it can build a one-click link —
 * neither is ever persisted (only the token's SHA-256 hash is stored). The link
 * points at the FRONTEND reset page, not this API: the SPA reads token + email
 * from the query string and POSTs them back to /api/v1/password/reset.
 */
final class PasswordResetLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $token,
        public readonly string $email,
        public readonly int $expiresInMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your Bexis password');
    }

    public function content(): Content
    {
        // $expiresInMinutes is a public property, so it is auto-passed to the
        // view; resetUrl is computed, so we hand it over explicitly.
        return new Content(
            view: 'emails.reset-password-link',
            with: ['resetUrl' => $this->resetUrl()],
        );
    }

    /**
     * urlencode() on the email keeps characters like '+' from being mangled in
     * the query string; the token is hex, so it needs no encoding.
     */
    private function resetUrl(): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');

        return $base.'/reset-password?token='.$this->token.'&email='.urlencode($this->email);
    }
}
