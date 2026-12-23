<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Company\Concerns\BelongsToCompany;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use Closure;
use Database\Factories\CompanyMembershipFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Role;

/**
 * Connects one User to one Company with its own canonical role (`role_id` FK
 * to Spatie's `roles` table), lifecycle status, per-company job title, and
 * membership timestamps.
 *
 * Security invariants & supported mutation path:
 * - Only `job_title` is fillable; `user_id`, `company_id`, `role_id`, `status`,
 *   `invited_by`, and lifecycle timestamps must always be assigned explicitly
 *   by trusted Actions/Repositories, never mass-assigned from request input.
 * - Permissions are evaluated strictly against this membership's active status
 *   and its canonical Spatie Role, never as global User roles.
 * - All role/status lifecycle mutations MUST go through
 *   `CompanyMembershipRepositoryInterface` (`changeRole`, `suspend`, `remove`),
 *   which serializes concurrent mutations under a parent `companies` row lock
 *   inside a transaction. Direct Eloquent `save()` / `delete()` calls that
 *   deactivate, demote, move, or delete an active `company_owner` outside a
 *   locked repository transaction are rejected outright.
 * - Bulk query-builder `update()` / `delete()` bypass Eloquent hooks and must
 *   never be used by application code to mutate membership roles or statuses.
 */
#[Fillable(['job_title'])]
class CompanyMembership extends Model
{
    /** @use HasFactory<CompanyMembershipFactory> */
    use BelongsToCompany, HasFactory;

    /**
     * Re-entrant per-company guard tracking active locked owner-mutation
     * transactions opened via `runLockedOwnerMutation()`.
     *
     * @var array<int, int>
     */
    private static array $lockedOwnerMutationDepth = [];

    /**
     * Executes a membership mutation inside a transaction that acquires a
     * `FOR UPDATE` row lock on the parent `companies` row first, serializing
     * concurrent owner mutations for that company without deadlocks.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function runLockedOwnerMutation(int $companyId, Closure $callback): mixed
    {
        return DB::transaction(static function () use ($companyId, $callback): mixed {
            Company::query()
                ->whereKey($companyId)
                ->lockForUpdate()
                ->first();

            self::$lockedOwnerMutationDepth[$companyId] = (self::$lockedOwnerMutationDepth[$companyId] ?? 0) + 1;

            try {
                return $callback();
            } finally {
                self::$lockedOwnerMutationDepth[$companyId]--;

                if (self::$lockedOwnerMutationDepth[$companyId] <= 0) {
                    unset(self::$lockedOwnerMutationDepth[$companyId]);
                }
            }
        });
    }

    private static function isInLockedOwnerMutation(int $companyId): bool
    {
        return (self::$lockedOwnerMutationDepth[$companyId] ?? 0) > 0
            && DB::transactionLevel() > 0;
    }

    protected static function booted(): void
    {
        static::saving(static function (self $membership): void {
            if (! $membership->exists || $membership->isDirty('role_id')) {
                $roleName = $membership->role_id !== null
                    ? Role::query()
                        ->whereKey($membership->role_id)
                        ->where('guard_name', 'web')
                        ->value('name')
                    : null;

                $enum = is_string($roleName) ? RoleName::tryFrom($roleName) : null;

                if ($enum === null || ! $enum->isCompanyRole()) {
                    throw new InvalidArgumentException('Only valid company staff roles may be assigned to a company membership.');
                }
            }

            if ($membership->exists && ($membership->isDirty('role_id') || $membership->isDirty('status') || $membership->isDirty('company_id'))) {
                $originalStatus = $membership->getOriginal('status');
                $originalStatusValue = $originalStatus instanceof MembershipStatus
                    ? $originalStatus->value
                    : (string) $originalStatus;
                $originalRoleId = $membership->getOriginal('role_id');
                $originalCompanyId = (int) $membership->getOriginal('company_id');

                $ownerRoleId = Role::query()
                    ->where('name', RoleName::CompanyOwner->value)
                    ->where('guard_name', 'web')
                    ->value('id');

                $wasActiveOwner = $ownerRoleId !== null
                    && $originalStatusValue === MembershipStatus::Active->value
                    && (int) $originalRoleId === (int) $ownerRoleId;

                $isStillActiveOwnerInSameCompany = $ownerRoleId !== null
                    && $membership->isActive()
                    && (int) $membership->role_id === (int) $ownerRoleId
                    && (int) $membership->company_id === $originalCompanyId;

                if ($wasActiveOwner && ! $isStillActiveOwnerInSameCompany) {
                    if (! self::isInLockedOwnerMutation($originalCompanyId)) {
                        throw new DomainException(
                            'Active company owner memberships must be modified through CompanyMembershipRepositoryInterface within a locked transaction.'
                        );
                    }

                    $otherActiveOwnerIds = self::query()
                        ->select('id')
                        ->forCompany($originalCompanyId)
                        ->active()
                        ->where('role_id', (int) $ownerRoleId)
                        ->where('id', '!=', $membership->getKey())
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->pluck('id');

                    if ($otherActiveOwnerIds->count() < 1) {
                        throw new DomainException('A company must retain at least one active company owner.');
                    }
                }
            }
        });

        static::deleting(static function (self $membership): void {
            // Always inspect persisted original attributes, never dirty in-memory values.
            $originalStatus = $membership->getOriginal('status');
            $originalStatusValue = $originalStatus instanceof MembershipStatus
                ? $originalStatus->value
                : (string) $originalStatus;
            $originalRoleId = $membership->getOriginal('role_id');
            $originalCompanyId = (int) $membership->getOriginal('company_id');

            if ($originalStatusValue !== MembershipStatus::Active->value) {
                return;
            }

            $ownerRoleId = Role::query()
                ->where('name', RoleName::CompanyOwner->value)
                ->where('guard_name', 'web')
                ->value('id');

            if ($ownerRoleId === null || (int) $originalRoleId !== (int) $ownerRoleId) {
                return;
            }

            // Allow deletion only if the parent company itself no longer exists.
            if (! Company::query()->whereKey($originalCompanyId)->exists()) {
                return;
            }

            if (! self::isInLockedOwnerMutation($originalCompanyId)) {
                throw new DomainException(
                    'Active company owner memberships cannot be deleted directly; use CompanyMembershipRepositoryInterface::remove().'
                );
            }

            $otherActiveOwnerIds = self::query()
                ->select('id')
                ->forCompany($originalCompanyId)
                ->active()
                ->where('role_id', (int) $ownerRoleId)
                ->where('id', '!=', $membership->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            if ($otherActiveOwnerIds->count() < 1) {
                throw new DomainException('A company must retain at least one active company owner.');
            }
        });
    }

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
