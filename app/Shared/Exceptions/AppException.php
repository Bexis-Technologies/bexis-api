<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use RuntimeException;

/**
 * Base exception for all application-level exceptions.
 *
 * Domain-specific exceptions should extend this class.
 * Use HTTP-aware subclasses (e.g. NotFoundException, ValidationException)
 * when the exception maps directly to an HTTP response.
 */
abstract class AppException extends RuntimeException
{
    public function __construct(
        string $message = '',
        private readonly string $userMessage = '',
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * A safe, user-facing version of the error message.
     * Falls back to the exception message if not explicitly set.
     */
    public function getUserMessage(): string
    {
        return $this->userMessage ?: $this->getMessage();
    }
}
