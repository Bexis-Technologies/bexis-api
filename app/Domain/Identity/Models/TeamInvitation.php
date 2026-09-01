<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Company\Models\Company;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/**
 * `role_id` IS fillable while `company_id` and `invited_by` are not — the
 * distinction is worth remembering:
 *
 *   - `role_id` is a legitimate choice the inviter makes, validated against
 *     RoleName::invitable().
 *   - `company_id` / `invited_by` are identity. They come from the
 *     authenticated user, never from the request body.
 *
 * `token_hash` is hidden: it is the only thing standing between an attacker and
 * joining someone else's company.
 */
#[Fillable(['email', 'role_id', 'token_hash', 'expires_at'])]
#[Hidden(['token_hash'])]
class TeamInvitation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Points at Spatie's Role model. `role_id` foreign-keys the `roles` table
     * Spatie manages.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * The column is `invited_by`, not `user_id`, so the foreign key has to be
     * named explicitly — Eloquent cannot infer it from the method name.
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Still open: not accepted, not revoked, not expired.
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    public function isPending(): bool
    {
        return is_null($this->accepted_at)
            && is_null($this->revoked_at)
            && $this->expires_at->isFuture();
    }
}
