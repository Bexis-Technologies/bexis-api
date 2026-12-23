<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Lifecycle state of a user's independent CandidateProfile.
 */
enum CandidateProfileStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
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
