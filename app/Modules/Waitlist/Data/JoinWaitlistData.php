<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Data;

use App\Modules\Waitlist\Enums\WaitlistType;

/**
 * Validated inputs for POST /api/v1/waitlist. `company` is nullable — job
 * seekers don't submit one; employers do (enforced in the Form Request).
 */
final readonly class JoinWaitlistData
{
    public function __construct(
        public WaitlistType $type,
        public string $name,
        public string $email,
        public ?string $company,
    ) {}
}
