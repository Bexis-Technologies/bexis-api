<?php

declare(strict_types=1);

namespace App\Modules\Company\Data;

/**
 * The validated POST /api/v1/register payload, as a typed, immutable value.
 *
 * This is the boundary object between the HTTP layer and the domain: the Form
 * Request validates the raw input, packs it into one of these via toDto(), and
 * the Action receives only this — never the request. Carrying data across the
 * boundary this way keeps the Action unit-testable and the data tamper-proof.
 *
 * The shape is also a whitelist. There is deliberately no `role`, `company_id`
 * or `status` here: those are server-decided invariants, so even a hostile
 * payload has nowhere to put them.
 *
 * `password` is the plaintext the user typed. It is hashed exactly once, when
 * the owner row is created, by the `password => 'hashed'` cast on the User
 * model — do not hash it here.
 */
final readonly class RegisterCompanyData
{
    public function __construct(
        public string $companyName,
        public string $name,
        public string $email,
        public string $password,
        public string $industry,
        public string $size,
        public string $country,
        public ?string $jobTitle = null,
    ) {}
}
