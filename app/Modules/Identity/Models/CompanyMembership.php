<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Company\Concerns\BelongsToCompany;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use Database\Factories\CompanyMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Role;

/**
 * Connects one User to one Company with its own canonical role (`role_id` FK
 * to Spatie's `roles` table), lifecycle status, per-company job title, and
 * membership timestamps.
 *
 * Security invariants:
 * - Only `job_title` is fillable; `user_id`, `company_id`, `role_id`, `status`,
 *   `invited_by`, and lifecycle timestamps must always be assigned explicitly
 *   by trusted Actions/Repositories, never mass-assigned from request input.
 * - Permissions are evaluated strictly against this membership's active status
 *   and its canonical Spatie Role, never as global User roles.
 */
#[Fillable(['job_title'])]
class CompanyMembership extends Model
{
    /** @use HasFactory<CompanyMembershipFactory> */
    use BelongsToCompany, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
            'suspended_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), MembershipStatus::Active->value);
    }

    public function scopeForUser(Builder $query, User|int $user): Builder
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        return $query->where($query->qualifyColumn('user_id'), $userId);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function roleName(): ?RoleName
    {
        $role = $this->role;

        if ($role === null) {
            return null;
        }

        return RoleName::tryFrom($role->name);
    }

    public function isCompanyOwner(): bool
    {
        return $this->hasRole(RoleName::CompanyOwner);
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole(RoleName::Administrator);
    }

    public function hasRole(RoleName|string $role): bool
    {
        $expected = $role instanceof RoleName ? $role->value : $role;

        return $this->role?->name === $expected;
    }

    /**
     * @param  list<RoleName|string>  $roles
     */
    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Evaluates a permission strictly through this active membership's
     * canonical Spatie Role. Never falls back to global User roles.
     */
    public function hasPermission(Permission|string $permission): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        $roleName = $this->roleName();
        if ($roleName === null || ! $roleName->isCompanyRole()) {
            return false;
        }

        $role = $this->role;
        if ($role === null) {
            return false;
        }

        $permissionName = $permission instanceof Permission ? $permission->value : $permission;

        try {
            return $role->hasPermissionTo($permissionName, 'web');
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    /**
     * Canonical permission strings granted by this active membership's role.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        if (! $this->isActive()) {
            return [];
        }

        $roleName = $this->roleName();
        if ($roleName === null || ! $roleName->isCompanyRole()) {
            return [];
        }

        $role = $this->role;
        if ($role === null) {
            return [];
        }

        return $role->permissions()
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->values()
            ->all();
    }

    protected static function newFactory(): CompanyMembershipFactory
    {
        return CompanyMembershipFactory::new();
    }
}
