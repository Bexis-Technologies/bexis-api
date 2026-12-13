<?php

declare(strict_types=1);

namespace App\Modules\Company\Enums;

/**
 * The company lifecycle, matching workflow stages 1-2.
 *
 *   Pending ──(Super Admin verifies)──> Active ──> Suspended
 *      │                                   ▲           │
 *      └──(Super Admin declines)──> Rejected└───────────┘
 *
 * Only the Super Admin moves a company out of Pending. Nothing a customer
 * does to their own account may change this value.
 */

/* the status will be functional in the logic, this is just the states */
enum CompanyStatus: string
{
    /** Signed up; waiting on a Super Admin to verify the business. */
    case Pending = 'pending';

    /** Verified — may complete onboarding, invite staff and post jobs. */
    case Active = 'active';

    /** Temporarily blocked (billing lapse, policy issue). Data retained. */
    case Suspended = 'suspended';

    /** Super Admin declined the business during verification. */
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending verification',
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Rejected => 'Rejected',
        };
    }

    /**
     * Whether the company may actually use the product. Gate every
     * tenant-scoped write behind this rather than testing `=== Active`
     * in scattered places.
     */
    public function canOperate(): bool
    {
        return $this === self::Active;
    }
}
