<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

/**
 * The validated POST /api/v1/email/verify payload, as a typed, immutable value.
 *
 * The boundary object between the HTTP layer and the domain: VerifyEmailRequest
 * validates the raw input and packs it here via toDto(); VerifyEmailAction
 * receives only this, never the request itself.
 */
final readonly class VerifyEmailData
{
    public function __construct(
        public string $code,
    ) {}
}
