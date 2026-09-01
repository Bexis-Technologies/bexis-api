<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Company\Models\Company;
use App\Shared\Enums\CompanySize;
use App\Shared\Enums\CompanyStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Company lives under App\Domain, so the parent Factory cannot guess the
     * model from the factory's name (it would look for App\Models\Company).
     * Bind it explicitly. This is the factory-side half of the link;
     * Company::newFactory() is the model-side half.
     *
     * @var class-string<Company>
     */
    protected $model = Company::class;

    /**
     * Factories run inside Model::unguarded(), which is why this can set
     * `status` even though it is excluded from $fillable. Trusted internal
     * code, so the mass-assignment guard steps aside.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'industry' => fake()->randomElement(['Technology', 'Finance', 'Healthcare', 'Education']),
            'size' => fake()->randomElement(CompanySize::values()),
            'country' => fake()->randomElement(['NG', 'US', 'GB', 'KE', 'ZA']),
            'status' => CompanyStatus::Pending,
        ];
    }

    /**
     * A company the Super Admin has verified — the precondition for most
     * tenant-scoped tests.
     */
    public function active(): static
    {
        return $this->state(fn () => [
            'status' => CompanyStatus::Active,
            'verified_at' => now(),
        ]);
    }

    public function onboarded(): static
    {
        return $this->active()->state(fn () => [
            'onboarding_completed_at' => now(),
        ]);
    }
}
