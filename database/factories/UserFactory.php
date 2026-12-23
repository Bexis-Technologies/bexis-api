<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * Creates a pure identity User with no company membership or candidate
     * profile. Attach relationships explicitly via `memberOf(...)`,
     * `candidate()`, or `superAdmin()`.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'job_title' => fake()->jobTitle(),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Attach a company membership for this user with the given company role.
     */
    public function memberOf(
        Company $company,
        RoleName $role = RoleName::Recruiter,
        MembershipStatus $status = MembershipStatus::Active,
        ?string $jobTitle = null,
    ): static {
        return $this->afterCreating(function (User $user) use ($company, $role, $status, $jobTitle): void {
            $roleModel = Role::findOrCreate($role->value, 'web');

            $membership = new CompanyMembership;
            $membership->forceFill([
                'user_id' => $user->getKey(),
                'company_id' => $company->getKey(),
                'role_id' => $roleModel->getKey(),
                'status' => $status,
                'job_title' => $jobTitle ?? $user->job_title,
                'joined_at' => $status === MembershipStatus::Active ? now() : null,
                'suspended_at' => $status === MembershipStatus::Suspended ? now() : null,
                'removed_at' => $status === MembershipStatus::Removed ? now() : null,
            ])->save();
        });
    }

    /**
     * Attach an independent CandidateProfile to this user.
     * Can be chained freely with `memberOf(...)`.
     */
    public function candidate(CandidateProfileStatus $status = CandidateProfileStatus::Active): static
    {
        return $this->afterCreating(function (User $user) use ($status): void {
            $profile = new CandidateProfile;
            $profile->forceFill([
                'user_id' => $user->getKey(),
                'status' => $status,
            ])->save();
        });
    }

    /**
     * Bexis platform staff: SuperAdmin remains a platform-level Spatie role.
     */
    public function superAdmin(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));
        });
    }

    /**
     * Signed up through Google: no password, email already proven by the
     * provider.
     */
    public function viaGoogle(): static
    {
        return $this->state(fn () => [
            'password' => null,
            'oauth_provider' => 'google',
            'oauth_provider_id' => (string) fake()->unique()->randomNumber(9, true),
            'email_verified_at' => now(),
            'avatar_url' => fake()->imageUrl(96, 96),
        ]);
    }
}
