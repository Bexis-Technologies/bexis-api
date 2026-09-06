<?php

declare(strict_types=1);

namespace App\Domain\Waitlist\Models;

use App\Shared\Enums\WaitlistType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * A single public waitlist signup. Deliberately simple — no relationships, no
 * secrets. The `type` column is cast to the WaitlistType enum so the rest of the
 * app works with a typed value, not a raw string.
 */

#[
    Fillable([
        'type',
        'name',
        'email',
        'company',
        'confirmation_sent_at',
    ]),
]
class WaitlistEntry extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WaitlistType::class,
            'confirmation_sent_at' => 'datetime',
        ];
    }
    
}
