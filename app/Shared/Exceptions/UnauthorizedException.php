<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

/**
 * Thrown when an authenticated user lacks permission to perform an action.
 * Maps to HTTP 403.
 */
final class UnauthorizedException extends AppException
{
    public function __construct(string $action = 'perform this action')
    {
        parent::__construct(
            message: "Unauthorized to {$action}.",
            userMessage: "You are not authorized to {$action}.",
        );
    }
}
