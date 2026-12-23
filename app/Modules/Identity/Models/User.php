<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Actions\IssueEmailVerificationCode;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Notifications\Contracts\Recipient;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Shared authentication and personal identity model ("one person, one account").
 *
 * Professional relationships are intentionally decoupled from this table:
 * - Company staff memberships live in `company_memberships` (many-to-many with
 *   per-company `role_id`, `status`, and `job_title`).
 * - Candidate identity lives in `candidate_profiles` (independent 1-to-1).
 * - Platform administration (`super_admin`) remains a platform-level Spatie
 *   role on this model.
 *
 * Mass-assignment is deliberately narrow (`email_verified_at` and
 * `oauth_provider*` are excluded; secrets are hidden).
 */
#[Fillable(['name', 'email', 'password', 'job_title', 'avatar_url'])]
#[Hidden([
    'password',
    'remember_token',
    'oauth_provider_id',
    'two_factor_secret',
    'two_factor_recovery_codes',
])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, Recipient
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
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

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_memberships')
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

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function emailVerificationTokens(): HasMany
    {
        return $this->hasMany(EmailVerificationToken::class);
    }

    public function passwordResetTokens(): HasMany
    {
        return $this->hasMany(PasswordResetToken::class);
    }

    /**
     * Invitations this user has sent out (Owner/Admin inviting their team).
     */
    public function sentInvitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class, 'invited_by');
    }

    /**
     * Bexis staff sit above tenancy as a platform-level Spatie role.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * Whether this user maintains an active, independent CandidateProfile.
     * Can coexist freely with any number of CompanyMembership records.
     */
    public function hasActiveCandidateProfile(): bool
    {
        if ($this->relationLoaded('candidateProfile')) {
            return $this->candidateProfile?->isActive() ?? false;
        }

        return $this->candidateProfile()->active()->exists();
    }

    public function isCandidate(): bool
    {
        return $this->hasActiveCandidateProfile();
    }

    public function membershipFor(Company|int $company): ?CompanyMembership
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        if ($this->relationLoaded('memberships')) {
            $match = $this->memberships->firstWhere('company_id', $companyId);

            return $match instanceof CompanyMembership ? $match : null;
        }

        return $this->memberships()
            ->with(['role', 'company'])
            ->forCompany($companyId)
            ->first();
    }

    public function activeMembershipFor(Company|int $company): ?CompanyMembership
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        if ($this->relationLoaded('activeMemberships')) {
            $match = $this->activeMemberships->firstWhere('company_id', $companyId);

            return $match instanceof CompanyMembership && $match->isActive() ? $match : null;
        }

        if ($this->relationLoaded('memberships')) {
            $match = $this->memberships->firstWhere('company_id', $companyId);

            return $match instanceof CompanyMembership && $match->isActive() ? $match : null;
        }

        return $this->activeMemberships()
            ->with(['role', 'company'])
            ->forCompany($companyId)
            ->first();
    }

    public function hasActiveMembershipFor(Company|int $company): bool
    {
        return $this->activeMembershipFor($company) !== null;
    }

    public function hasAnyActiveCompanyMembership(): bool
    {
        if ($this->relationLoaded('activeMemberships')) {
            return $this->activeMemberships->contains(
                static fn (CompanyMembership $membership): bool => $membership->isActive()
            );
        }

        if ($this->relationLoaded('memberships')) {
            return $this->memberships->contains(
                static fn (CompanyMembership $membership): bool => $membership->isActive()
            );
        }

        return $this->activeMemberships()->exists();
    }

    /**
     * Whether this user has at least one active membership in a company whose
     * status allows Employer portal access (Pending or Active).
     */
    public function hasEligibleCompanyMembership(): bool
    {
        return $this->activeMemberships()
            ->whereHas('company', static function ($query): void {
                $query->whereIn('status', [
                    CompanyStatus::Pending->value,
                    CompanyStatus::Active->value,
                ]);
            })
            ->exists();
    }

    /**
     * Whether this user is an active company member — either for a specific
     * company (when provided) or for at least one company overall.
     *
     * Never excludes users who also maintain an independent CandidateProfile.
     */
    public function isCompanyMember(Company|int|null $company = null): bool
    {
        if ($this->isSuperAdmin()) {
            return false;
        }

        if ($company !== null) {
            return $this->hasActiveMembershipFor($company);
        }

        return $this->hasAnyActiveCompanyMembership();
    }

    public function isCompanyOwnerFor(Company|int $company): bool
    {
        return $this->activeMembershipFor($company)?->isCompanyOwner() ?? false;
    }

    public function hasCompanyRole(Company|int $company, RoleName|string $role): bool
    {
        return $this->activeMembershipFor($company)?->hasRole($role) ?? false;
    }

    public function hasCompanyPermission(Company|int $company, Permission|string $permission): bool
    {
        return $this->activeMembershipFor($company)?->hasPermission($permission) ?? false;
    }

    /**
     * Active memberships whose companies permit Employer portal entry.
     *
     * @return Collection<int, CompanyMembership>
     */
    public function eligibleCompanyMemberships(): Collection
    {
        return $this->activeMemberships()
            ->with(['role', 'company'])
            ->whereHas('company', static function ($query): void {
                $query->whereIn('status', [
                    CompanyStatus::Pending->value,
                    CompanyStatus::Active->value,
                ]);
            })
            ->orderBy('id')
            ->get();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isSuperAdmin();
    }

    public function hasVerifiedEmail(): bool
    {
        return ! is_null($this->email_verified_at);
    }

    /**
     * `forceFill` bypasses mass-assignment on purpose — this is our own trusted
     * code granting verification, exactly the case the guard exists to keep
     * request input out of.
     */
    public function markEmailAsVerified(): bool
    {
        return $this->forceFill(['email_verified_at' => now()])->save();
    }

    public function sendEmailVerificationNotification(): void
    {
        app(IssueEmailVerificationCode::class)->execute($this);
    }

    public function getEmailForVerification(): string
    {
        return $this->email;
    }

    /**
     * Google/Microsoft sign-ups have no password, so anything offering
     * "change password" or password login must check this first.
     */
    public function hasPassword(): bool
    {
        return ! is_null($this->password);
    }

    public function notificationEmail(): string
    {
        return $this->email;
    }

    public function notificationName(): ?string
    {
        return $this->name;
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
