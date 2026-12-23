<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Data\ResetPasswordData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Validates POST /api/v1/password/reset and POST /reset-password.
 *
 * Only the SHAPE is checked here — a token and a well-formed email are present,
 * and the new password meets policy (min 8, confirmed). Whether the token is
 * actually valid / unexpired is the Action's job, and a failure there is one
 * generic 422 rather than a field error. No `exists:users`, for the same
 * enumeration-oracle reason as the forgot request.
 */
final class ResetPasswordRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function toDto(): ResetPasswordData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new ResetPasswordData(
            email: (string) $validated['email'],
            token: (string) $validated['token'],
            password: (string) $validated['password'],
        );
    }
}
