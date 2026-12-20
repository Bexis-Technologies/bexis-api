<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Identity\Enums\RoleName;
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
     * `company_id` is deliberately not set here. Attach a company explicitly in
     * tests — `User::factory()->for(Company::factory())->create()` — so that a
     * test which forgets tenancy fails loudly instead of silently passing
     * against a null company.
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
     * Attach a platform role after the user exists.
     *
     * assignRole() writes to Spatie's model_has_roles pivot, which needs the
     * user's id to exist first — hence afterCreating rather than a state.
     *
     * Role::findOrCreate keeps the factory usable in tests that did not run
     * RoleSeeder. The role is created without its permission set, which is fine
     * for tests asserting on roles; tests that assert on permissions should
     * seed(RoleSeeder::class) so the enum matrix is applied.
     */
    public function withRole(RoleName $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            $user->assignRole(Role::findOrCreate($role->value, 'web'));
        });
    }

    public function owner(): static
    {
        return $this->withRole(RoleName::CompanyOwner);
    }

    public function hrManager(): static
    {
        return $this->withRole(RoleName::HrManager);
    }

    public function recruiter(): static
    {
        return $this->withRole(RoleName::Recruiter);
    }

    public function administrator(): static
    {
        return $this->withRole(RoleName::Administrator);
    }

    /**
     * Self-registered candidate account: always has company_id = null.
     */
    public function candidate(): static
    {
        return $this->withRole(RoleName::Candidate)
            ->state(fn () => ['company_id' => null]);
    }

    /**
     * Bexis staff. Note super admins have no company_id — they sit above
     * tenancy rather than inside a tenant.
     */
    public function superAdmin(): static
    {
        return $this->withRole(RoleName::SuperAdmin)
            ->state(fn () => ['company_id' => null]);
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
