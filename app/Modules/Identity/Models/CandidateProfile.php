<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use Database\Factories\CandidateProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Role;

/**
 * Independent 1-to-1 candidate identity attached to a User account.
 *
 * Represents the person's job-seeking profile (summary, future CV/resume,
 * history, skills, preferences) and coexists independently with any number of
 * CompanyMembership records. Contains no company tenancy or employer
 * permissions, and is distinct from job applications.
 */
#[Fillable(['summary'])]
class CandidateProfile extends Model
{
    /** @use HasFactory<CandidateProfileFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CandidateProfileStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), CandidateProfileStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === CandidateProfileStatus::Active;
    }

    /**
     * Evaluates a candidate-scoped permission from the canonical `candidate`
     * role in the roles/permissions catalogue.
     */
    public function hasPermission(Permission|string $permission): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        $role = Role::query()
            ->where('name', RoleName::Candidate->value)
            ->where('guard_name', 'web')
            ->first();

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
     * Canonical candidate-only permission names from the roles catalogue.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        if (! $this->isActive()) {
            return [];
        }

        $role = Role::query()
            ->where('name', RoleName::Candidate->value)
            ->where('guard_name', 'web')
            ->first();

        if ($role === null) {
            return [];
        }

        return $role->permissions()
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->values()
            ->all();
    }

    protected static function newFactory(): CandidateProfileFactory
    {
        return CandidateProfileFactory::new();
    }
}
