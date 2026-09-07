<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/**
 * Which audience a waitlist signup came from — the modal's toggle.
 *
 * "I'm looking for a job" → JobSeeker; "I'm hiring" → Employer. The Employer
 * path additionally captures a company name; JobSeeker does not.
 */
enum WaitlistType: string
{
    case JobSeeker = 'job_seeker';
    case Employer = 'employer';

    public function label(): string
    {
        return match ($this) {
            self::JobSeeker => "I'm looking for a job",
            self::Employer => "I'm hiring",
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
