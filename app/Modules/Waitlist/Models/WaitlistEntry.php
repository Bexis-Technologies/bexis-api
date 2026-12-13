<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Models;

use App\Modules\Notifications\Contracts\Recipient;
use App\Modules\Waitlist\Enums\WaitlistType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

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
class WaitlistEntry extends Model implements Recipient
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

    public function notificationEmail(): string
    {
        return $this->email;
    }

    public function notificationName(): ?string
    {
        return $this->name;
    }
}
