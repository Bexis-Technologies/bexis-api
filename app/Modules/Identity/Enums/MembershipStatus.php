<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Lifecycle state of a user's membership within a specific company.
 *
 * Suspending or removing a membership affects ONLY that user-company pair;
 * the underlying User account, CandidateProfile, and memberships in other
 * companies remain completely unaffected.
 */
enum MembershipStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Removed = 'removed';

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Removed => 'Removed',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
