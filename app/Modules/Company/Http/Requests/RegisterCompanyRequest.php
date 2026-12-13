<?php

declare(strict_types=1);

namespace App\Modules\Company\Http\Requests;

use App\Modules\Company\Data\RegisterCompanyData;
use App\Modules\Company\Enums\CompanySize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the public POST /api/v1/register payload and packs it into a
 * RegisterCompanyData DTO for the Action.
 *
 * Note what is deliberately absent: no `role`, `status` or `company_id` rules,
 * because the endpoint never accepts them. Privilege and tenancy are assigned
 * by the server, so there is no field for a caller to smuggle them through.
 */
final class RegisterCompanyRequest extends FormRequest
{
    /**
     * Registration is public: there is no authenticated user and no existing
     * resource to authorize against. Abuse is bounded by the route's `throttle`
     * middleware, not by an authorization check here.
     */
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
            'company_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'industry' => ['required', 'string', 'max:255'],
            'size' => ['required', 'string', Rule::in(CompanySize::values())],
            'country' => ['required', 'string', 'size:2'],
            'job_title' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'size.in' => 'The selected company size is not one of the allowed options.',
            'country.size' => 'Country must be a 2-letter ISO code (e.g. NG, US).',
            'password.confirmed' => 'The password confirmation does not match.',
        ];
    }

    public function toDto(): RegisterCompanyData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new RegisterCompanyData(
            companyName: $validated['company_name'],
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            industry: $validated['industry'],
            size: $validated['size'],
            country: $validated['country'],
            jobTitle: $validated['job_title'] ?? null,
        );
    }
}
