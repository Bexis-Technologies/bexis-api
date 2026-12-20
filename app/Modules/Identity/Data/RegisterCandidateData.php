<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

/**
 * Validated candidate registration payload.
 *
 * Whitelist-only DTO: there is deliberately no `role`, `company_id`, or
 * `status` property so submitted payloads can never escalate privileges or
 * attach a candidate to a company tenant.
 */
final readonly class RegisterCandidateData
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}
}
