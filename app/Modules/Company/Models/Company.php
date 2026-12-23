<?php

declare(strict_types=1);

namespace App\Modules\Company\Models;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\TeamInvitation;
use App\Modules\Identity\Models\User;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * `status`, `verified_at` and `onboarding_completed_at` are deliberately NOT
 * fillable: they are lifecycle state only Bexis may change. If `status` were
 * fillable, a registration payload of {"status": "active"} would let a company
 * skip Super Admin verification entirely.
 *
 * `slug` is fillable because the register Action passes a value it generated
 * itself. The protection there is passing `$request->validated()` — which only
 * ever returns keys that have validation rules — never `$request->all()`.
 */
#[Fillable([
    'name',
    'slug',
    'industry',
    'size',
    'website',
    'logo',
    'description',
    'country',
    'state',
    'city',
    'address',
    'phone',
    'timezone',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'verified_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    public function activeMemberships(): HasMany
    {
        return $this->memberships()->active();
    }

    /**
     * All users linked to this company via `company_memberships`.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_memberships')
            ->withPivot([
                'id',
                'role_id',
                'status',
                'job_title',
                'invited_by',
                'joined_at',
                'suspended_at',
                'removed_at',
            ])
            ->withTimestamps();
    }

    /**
     * Active CompanyOwner members of this specific company.
     */
    public function owners(): BelongsToMany
    {
        return $this->users()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->whereExists(static function ($query): void {
                $query->selectRaw('1')
                    ->from('roles')
                    ->whereColumn('roles.id', 'company_memberships.role_id')
                    ->where('roles.name', RoleName::CompanyOwner->value);
            });
    }

    public function teamInvitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class);
    }

    public function isVerified(): bool
    {
        return ! is_null($this->verified_at);
    }

    /**
     * Whether the company may use the product. Delegates to the enum so the rule
     * lives in exactly one place. Gate tenant-scoped writes behind this.
     */
    public function canOperate(): bool
    {
        return $this->status->canOperate();
    }

    public function hasCompletedOnboarding(): bool
    {
        return ! is_null($this->onboarding_completed_at);
    }

    /**
     * Domain-namespaced models sit outside App\Models, so Laravel's default
     * factory resolver cannot find CompanyFactory on its own. Wire it explicitly.
     */
    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
