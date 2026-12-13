<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Which audience a waitlist signup came from - the modal's toggle.
 *
 * "I'm looking for a job" -> Candidate; "I'm hiring" -> Employer. The Employer
 * path additionally captures a company name; Candidate does not.
 *
 * Implements Filament's contracts so a Select built from the enum class gets
 * human labels and a badge colour without a hand-maintained options array.
 */
enum WaitlistType: string implements HasColor, HasLabel
{
    case Candidate = 'candidate';
    case Employer = 'employer';

    public function label(): string
    {
        return match ($this) {
            self::Candidate => "I'm looking for a job",
            self::Employer => "I'm hiring",
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Candidate => 'success',
            self::Employer => 'info',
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
