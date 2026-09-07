<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

/**
 * Thrown when a password-reset attempt presents a token that is unknown, already
 * used, or expired — or an email with no account behind it. Maps to HTTP 422.
 *
 * One generic message covers every case on purpose: revealing WHICH part failed
 * would tell an attacker whether an email is registered, or that a guessed token
 * was "close." Same oracle-avoidance rule as InvalidVerificationCodeException.
 */
final class InvalidResetTokenException extends AppException
{
    public function __construct()
    {
        $message = 'This password reset link is invalid or has expired.';

        parent::__construct(
            message: $message,
            userMessage: $message,
        );
    }
}
