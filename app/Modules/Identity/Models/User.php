<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Company\Concerns\BelongsToCompany;
use App\Modules\Identity\Actions\IssueEmailVerificationCode;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Notifications\Contracts\Recipient;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Mass-assignment is deliberately narrow. Each omission has a reason:
 *
 *   - `company_id` — tenancy. Always create users through the relationship
 *     (`$company->users()->create(...)`), which sets the key directly. If it
 *     were fillable, a crafted payload could plant a user in another company.
 *   - `email_verified_at` — proof of inbox ownership. Only the verification
 *     flow may set it (see markEmailAsVerified()).
 *   - `oauth_provider`, `oauth_provider_id` — identity, set by the OAuth
 *     callback. Fillable would let anyone claim a Google account.
 *
 * `oauth_provider_id` is also hidden so it never leaks in a JSON response.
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
    use BelongsToCompany, HasApiTokens, HasFactory, HasRoles, Notifiable;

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
     * Bexis staff sit above tenancy. Delegates to Spatie's hasRole() (from the
     * HasRoles trait); passing the enum's ->value keeps the check readable and
     * typo-proof at the call site.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin->value);
    }

    public function isCandidate(): bool
    {
        return $this->hasRole(RoleName::Candidate->value);
    }

    public function isCompanyOwner(): bool
    {
        return $this->hasRole(RoleName::CompanyOwner->value);
    }

    /**
     * Whether this user belongs to a company tenant as company staff (never
     * SuperAdmin and never Candidate).
     */
    public function isCompanyMember(): bool
    {
        if ($this->isSuperAdmin() || $this->isCandidate() || $this->company_id === null) {
            return false;
        }

        return $this->hasAnyRole(
            array_map(static fn (RoleName $role): string => $role->value, RoleName::companyRoles())
        );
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
