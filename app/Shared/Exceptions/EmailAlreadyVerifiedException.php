<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

/**
 * Thrown when a user asks to resend a verification code but their email is
 * already verified — there is nothing to send. Maps to HTTP 422.
 */
final class EmailAlreadyVerifiedException extends AppException
{
    public function __construct()
    {
        $message = 'Your email address is already verified.';

        parent::__construct(
            message: $message,
            userMessage: $message,
        );
    }
}
