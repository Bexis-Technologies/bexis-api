<?php

declare(strict_types=1);

namespace App\Modules\Company\Enums;

/**
 * Company headcount buckets, as shown in the signup form's "Company Size"
 * select.
 *
 * Keep these values stable: workflow stage 4 picks a subscription plan from
 * team size, so renaming a bucket means touching pricing logic.
 */
enum CompanySize: string
{
    case Micro = '1-10';
    case Small = '11-50';
    case Medium = '51-200';
    case Large = '201-500';
    case Enterprise = '500+';

    public function label(): string
    {
        return match ($this) {
            self::Enterprise => '500+ employees',
            default => $this->value.' employees',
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
