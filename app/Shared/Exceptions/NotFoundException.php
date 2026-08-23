<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

/**
 * Thrown when a requested resource cannot be found.
 * Maps to HTTP 404.
 */
final class NotFoundException extends AppException
{
    public function __construct(string $resource = 'Resource', string $identifier = '')
    {
        $message = $identifier
            ? "{$resource} [{$identifier}] not found."
            : "{$resource} not found.";

        parent::__construct(
            message: $message,
            userMessage: $message,
        );
    }
}
