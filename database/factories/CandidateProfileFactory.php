<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Models\CandidateProfile;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidateProfile>
 */
class CandidateProfileFactory extends Factory
{
    protected $model = CandidateProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => CandidateProfileStatus::Active,
            'summary' => null,
        ];
    }

    public function suspended(): static
    {
        return $this->state(static fn (): array => [
            'status' => CandidateProfileStatus::Suspended,
        ]);
    }
}
