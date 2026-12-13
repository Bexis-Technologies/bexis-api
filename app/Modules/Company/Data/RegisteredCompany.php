<?php

declare(strict_types=1);

namespace App\Modules\Company\Data;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\User;

/**
 * The result of RegisterCompanyAction: the persisted company, its owner, and
 * the freshly minted Sanctum token (the raw value, shown to the client exactly
 * once). Returning a typed object rather than a model or a loose array keeps
 * the Action's contract explicit and lets the controller destructure it.
 */
final readonly class RegisteredCompany
{
    public function __construct(
        public Company $company,
        public User $owner,
        public string $token,
    ) {}
}
