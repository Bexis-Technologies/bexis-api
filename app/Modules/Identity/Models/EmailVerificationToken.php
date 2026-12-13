<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `user_id` is intentionally NOT fillable: always create these through the
 * relationship (`$user->emailVerificationTokens()->create(...)`) so the owner
 * can never come from request input.
 *
 * `token_hash` is hidden — the raw code only ever lives in the email; the DB
 * stores the SHA-256 hash and it must never surface in a JSON response.
 */
#[Fillable(['token_hash', 'expires_at'])]
#[Hidden(['token_hash'])]
class EmailVerificationToken extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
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

    public function isUsable(): bool
    {
        return is_null($this->consumed_at) && $this->expires_at->isFuture();
    }

    public function markConsumed(): bool
    {
        return $this->forceFill(['consumed_at' => now()])->save();
    }
}
