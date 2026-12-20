<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Data\RegisterCandidateData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates public Candidate registration (`POST /register/candidate`) and
 * packs validated input into a whitelist-only RegisterCandidateData DTO.
 *
 * Deliberately excludes `role`, `company_id`, and `status` so submitted input
 * can never escalate privileges or attach a candidate to a company.
 */
final class RegisterCandidateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.confirmed' => 'The password confirmation does not match.',
        ];
    }

    public function toDto(): RegisterCandidateData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new RegisterCandidateData(
            name: (string) $validated['name'],
            email: (string) $validated['email'],
            password: (string) $validated['password'],
        );
    }
}
