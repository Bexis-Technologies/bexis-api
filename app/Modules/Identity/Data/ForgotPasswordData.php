<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

/**
 * The single field POST /password/forgot accepts: the email to send a reset
 * link to. Whether an account actually exists for it is decided downstream (and
 * never revealed).
 */
final readonly class ForgotPasswordData
{
    public function __construct(
        public string $email,
    ) {}
}
