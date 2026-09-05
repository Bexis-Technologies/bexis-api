<?php

declare(strict_types=1);

namespace App\Domain\Identity\DTOs;

/**
 * The validated inputs for POST /password/reset: email + raw token identify the
 * reset request; password is the new plaintext (hashed on save by the model's
 * `password => 'hashed'` cast — never hashed by hand).
 */
final readonly class ResetPasswordData
{
    public function __construct(
        public string $email,
        public string $token,
        public string $password,
    ) {}
}
