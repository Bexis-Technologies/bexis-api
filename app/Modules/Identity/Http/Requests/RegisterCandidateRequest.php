<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Data\RegisterCandidateData;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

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

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => Str::lower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:255',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && app(UserRepositoryInterface::class)->findByEmail($value) !== null) {
                        $fail(__('validation.unique', ['attribute' => $attribute]));
                    }
                },
            ],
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
