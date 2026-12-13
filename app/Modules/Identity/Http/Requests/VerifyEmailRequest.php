<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Data\VerifyEmailData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the POST /api/v1/email/verify payload and packs it into a
 * VerifyEmailData DTO for the Action.
 *
 * The route sits behind auth:sanctum, so identity is already established and
 * authorize() has nothing to gate — it returns true. This class only checks the
 * SHAPE of the code; whether it actually matches a token is the Action's job.
 */
final class VerifyEmailRequest extends FormRequest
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
            // digits:6 accepts leading zeros ("007321"): it checks for exactly
            // six digit characters, not a numeric value.
            'code' => ['required', 'string', 'digits:6'],
        ];
    }

    public function toDto(): VerifyEmailData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new VerifyEmailData(
            code: (string) $validated['code'],
        );
    }
}
