<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

/**
 * Too many failed attempts against a short-lived verification code.
 *
 * A 6-digit code is small enough to brute-force, so a token row records wrong
 * guesses and refuses further tries once the cap is reached. Rendered as HTTP
 * 429; the client should request a fresh code instead.
 */
final class TooManyVerificationAttemptsException extends AppException
{
    public function __construct()
    {
        $message = 'Too many incorrect attempts. Request a new verification code.';

        parent::__construct(
            message: $message,
            userMessage: $message,
        );
    }
}
