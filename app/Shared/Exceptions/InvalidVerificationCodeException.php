<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

/**
 * Thrown when a submitted email-verification code does not match a usable token
 * (wrong, already used, or expired). Maps to HTTP 422.
 *
 * The message is deliberately generic and identical for every failure mode: the
 * API must never reveal WHICH one, or it hands an attacker an oracle.
 */
final class InvalidVerificationCodeException extends AppException
{
    public function __construct()
    {
        $message = 'The verification code is invalid or has expired.';

        parent::__construct(
            message: $message,
            userMessage: $message,
        );
    }
}
