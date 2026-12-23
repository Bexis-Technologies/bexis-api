<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape for a user. An explicit allow-list: sensitive columns
 * (password, oauth_provider_id, remember_token) can never appear here because
 * they are simply not named.
 *
 * Preserves the `/api/v1` response contract (`roles` list) while deriving
 * company roles from active `company_memberships`, candidate identity from
 * active `candidate_profiles`, and platform roles from Spatie (`super_admin`).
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
            'roles' => $this->resolvedRoleNames(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<string>
     */
    private function resolvedRoleNames(): array
    {
        $roles = $this->getRoleNames()->values()->all();

        $membershipRoles = $this->activeMemberships()
            ->with('role')
            ->get()
            ->map(static fn (CompanyMembership $membership): ?string => $membership->role?->name)
            ->filter()
            ->values()
            ->all();

        $roles = array_merge($roles, $membershipRoles);

        if ($this->hasActiveCandidateProfile()) {
            $roles[] = RoleName::Candidate->value;
        }

        return array_values(array_unique($roles));
    }
}
