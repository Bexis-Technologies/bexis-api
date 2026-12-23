<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates `POST /employer/context` requests for switching the web session's
 * active company workspace.
 */
final class SwitchCompanyContextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function companyId(): int
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return (int) $validated['company_id'];
    }
}
