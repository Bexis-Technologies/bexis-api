<?php

declare(strict_types=1);

namespace App\Modules\Waitlist\Http\Requests;

use App\Modules\Waitlist\Data\JoinWaitlistData;
use App\Modules\Waitlist\Enums\WaitlistType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Validates POST /api/v1/waitlist.
 *
 * The toggle in the UI ("looking for a job" vs "I'm hiring") arrives as `type`.
 * `company` is required ONLY when hiring (type=employer); job seekers omit it.
 * That single conditional is the only non-trivial rule in the whole slice.
 */
final class JoinWaitlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // public endpoint — anyone may join
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', new Enum(WaitlistType::class)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'company' => ['required_if:type,'.WaitlistType::Employer->value, 'nullable', 'string', 'max:255'],
        ];
    }

    public function toDto(): JoinWaitlistData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new JoinWaitlistData(
            type: WaitlistType::from((string) $validated['type']),
            name: (string) $validated['name'],
            email: (string) $validated['email'],
            company: isset($validated['company']) ? (string) $validated['company'] : null,
        );
    }
}
