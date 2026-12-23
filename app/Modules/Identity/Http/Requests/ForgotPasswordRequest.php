<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Data\ForgotPasswordData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Validates POST /api/v1/password/forgot and POST /forgot-password.
 *
 * Note what is deliberately ABSENT: no `exists:users` rule. Requiring the email
 * to exist would turn this endpoint into a user-enumeration oracle — a 422 would
 * mean "no such account." We validate only the shape; whether an account exists
 * is handled silently by the Action.
 */
final class ForgotPasswordRequest extends FormRequest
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
        ];
    }

    public function toDto(): ForgotPasswordData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new ForgotPasswordData(
            email: (string) $validated['email'],
        );
    }
}
