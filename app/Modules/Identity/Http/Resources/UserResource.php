<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape for a user's OWN identity response (registration, email
 * verification, verification resend). An explicit allow-list: sensitive
 * columns (password, oauth_provider_id, remember_token) can never appear here
 * because they are simply not named.
 *
 * Self-identity boundary:
 * - This resource is for self-identity responses ONLY. Future employer-facing
 *   company-member listings MUST use a separate company-scoped resource (e.g.
 *   `CompanyMemberResource`) that never exposes private candidate identity.
 * - `candidate` is only included in `roles` when serializing the authenticated
 *   user's own record (or during unauthenticated self-registration).
 *
 * Legacy `/api/v1` compatibility note:
 * - The `roles` field is a compatibility summary only — NEVER an authorization
 *   source. All company authorization is enforced server-side against the
 *   target company's active `CompanyMembership`.
 * - Only platform-level `super_admin` is read from global Spatie roles (never
 *   orphaned/legacy company pivots in `model_has_roles`).
 * - Company roles stay contextual: when an explicit company context (`{company}`
 *   or `X-Company-Id`) is present, only THAT company's active role is included;
 *   otherwise a single-company user's active role is surfaced for legacy `/api/v1`
 *   compatibility, while multi-company users without explicit company context do
 *   NOT receive a flattened cross-company role union.
 *
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'job_title' => $this->job_title,
            'avatar_url' => $this->avatar_url,
            'email_verified' => $this->hasVerifiedEmail(),
            'roles' => $this->resolvedRoleNames($request),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<string>
     */
    private function resolvedRoleNames(Request $request): array
    {
        $roles = [];

        // Platform-level role only — never expose untouched/orphaned legacy
        // company pivots that may remain in `model_has_roles`.
        if ($this->isSuperAdmin()) {
            $roles[] = RoleName::SuperAdmin->value;
        }

        $companyRole = $this->resolveContextualCompanyRole($request);
        if ($companyRole !== null) {
            $roles[] = $companyRole;
        }

        // Only disclose candidate identity when serializing the user's own
        // account (never when an employer or another user views this record).
        $authenticatedUser = $request->user();
        $isSelf = $authenticatedUser === null || $authenticatedUser->is($this->resource);

        if ($isSelf && $this->hasActiveCandidateProfile()) {
            $roles[] = RoleName::Candidate->value;
        }

        return array_values(array_unique($roles));
    }

    private function resolveContextualCompanyRole(Request $request): ?string
    {
        $route = $request->route();
        $hasExplicitContext = ($route !== null && $route->hasParameter('company'))
            || $request->headers->has(ActiveCompanyContext::HEADER_NAME);

        if ($hasExplicitContext) {
            $membership = app(ActiveCompanyContext::class)->resolveForRequest(
                $request,
                $this->resource,
                requirePortalEligibleCompany: false,
                allowFallback: false,
            );

            return $membership?->role?->name;
        }

        // Reuse already eager-loaded memberships when available to avoid N+1 queries.
        $activeMemberships = match (true) {
            $this->relationLoaded('activeMemberships') => $this->activeMemberships
                ->filter(static fn (CompanyMembership $membership): bool => $membership->isActive())
                ->values(),
            $this->relationLoaded('memberships') => $this->memberships
                ->filter(static fn (CompanyMembership $membership): bool => $membership->isActive())
                ->values(),
            default => $this->activeMemberships()->with('role')->limit(2)->get(),
        };

        // Preserve single-company `/api/v1` compatibility (e.g. POST /api/v1/register),
        // without flattening roles across multiple companies when context is unspecified.
        if ($activeMemberships->count() !== 1) {
            return null;
        }

        /** @var CompanyMembership $singleMembership */
        $singleMembership = $activeMemberships->first();

        return $singleMembership->role?->name;
    }
}
