<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Company\Models\Company;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<CompanyMembership>
 */
class CompanyMembershipFactory extends Factory
{
    protected $model = CompanyMembership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $role = Role::findOrCreate(RoleName::Recruiter->value, 'web');

        return [
            'user_id' => User::factory(),
            'company_id' => Company::factory(),
            'role_id' => $role->getKey(),
            'status' => MembershipStatus::Active,
            'job_title' => fake()->jobTitle(),
            'invited_by' => null,
            'joined_at' => now(),
            'suspended_at' => null,
            'removed_at' => null,
        ];
    }

    public function withRole(RoleName $roleName): static
    {
        return $this->state(static function () use ($roleName): array {
            $role = Role::findOrCreate($roleName->value, 'web');

            return ['role_id' => $role->getKey()];
        });
    }

    public function owner(): static
    {
        return $this->withRole(RoleName::CompanyOwner);
    }

    public function administrator(): static
    {
        return $this->withRole(RoleName::Administrator);
    }

    public function hrManager(): static
    {
        return $this->withRole(RoleName::HrManager);
    }

    public function recruiter(): static
    {
        return $this->withRole(RoleName::Recruiter);
    }

    public function suspended(): static
    {
        return $this->state(static fn (): array => [
            'status' => MembershipStatus::Suspended,
            'suspended_at' => now(),
        ]);
    }

    public function removed(): static
    {
        return $this->state(static fn (): array => [
            'status' => MembershipStatus::Removed,
            'removed_at' => now(),
        ]);
    }
}
