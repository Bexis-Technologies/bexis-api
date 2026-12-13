<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single-use password-reset token. Deliberately a twin of
 * EmailVerificationToken: `user_id` is set through the relationship (never
 * fillable, so it can't come from request input), and only the SHA-256 hash of
 * the token is stored — the raw token lives solely in the emailed reset link.
 *
 * (No isUsable() here — the email-verify model carried one that went unused once
 * scopeUsable() existed; we skip the dead code this time.)
 */
#[Fillable(['token_hash', 'expires_at'])]
#[Hidden(['token_hash'])]
class PasswordResetToken extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Unconsumed and not yet expired.
     */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('consumed_at')->where('expires_at', '>', now());
    }

    /**
     * `forceFill` bypasses mass-assignment on purpose — burning the token is our
     * own trusted write, exactly what the guard exists to keep request input out of.
     */
    public function markConsumed(): bool
    {
        return $this->forceFill(['consumed_at' => now()])->save();
    }
}
