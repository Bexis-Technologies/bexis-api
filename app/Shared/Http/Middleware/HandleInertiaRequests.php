<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use App\Modules\Identity\Support\PortalRedirectResolver;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Shares the minimum browser state every Inertia page needs.
 *
 * Scoped to the Inertia route group in routes/web.php only. It is deliberately
 * not global: Filament and Livewire have their own session/prop pipeline and
 * must not receive Inertia headers or responses.
 *
 * Context-safety invariant:
 * - `auth.user.roles` and `auth.user.permissions` reflect ONLY the active
 *   portal/company context — never a union of permissions across multiple
 *   companies, and never leaking company permissions into Candidate views.
 */
final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly ActiveCompanyContext $companyContext,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => fn (): array => $this->authPayload($request),
            'flash' => [
                'status' => fn (): ?string => $request->session()->get('status'),
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function authPayload(Request $request): array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return [
                'user' => null,
                'active_context' => null,
                'memberships' => [],
            ];
        }

        $isSuperAdmin = $user->isSuperAdmin();
        $hasCandidateProfile = $user->hasActiveCandidateProfile();

        if ($isSuperAdmin) {
            return [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'company_id' => null,
                    'email_verified' => $user->hasVerifiedEmail(),
                    'is_super_admin' => true,
                    'has_candidate_profile' => $hasCandidateProfile,
                    'roles' => [RoleName::SuperAdmin->value],
                    'permissions' => [],
                ],
                'active_context' => [
                    'portal' => 'admin',
                    'company_id' => null,
                    'membership_id' => null,
                    'role' => RoleName::SuperAdmin->value,
                    'permissions' => [],
                ],
                'memberships' => [],
            ];
        }

        $eligibleMemberships = $user->eligibleCompanyMemberships();
        $isCandidatePath = $request->is('candidate') || $request->is('candidate/*');
        $isEmployerPath = $request->is('employer') || $request->is('employer/*');

        $portal = null;
        $contextCompanyId = null;
        $contextMembershipId = null;
        $contextRole = null;
        $roles = [];
        $permissions = [];

        if ($isCandidatePath && $hasCandidateProfile) {
            // Do not resolve or mutate active_company_id on Candidate routes.
            $portal = PortalRedirectResolver::PORTAL_CANDIDATE;
            $contextRole = RoleName::Candidate->value;
            $roles = [RoleName::Candidate->value];
            $permissions = $user->candidateProfile?->permissionNames() ?? [];
        } elseif ($eligibleMemberships->isNotEmpty()) {
            $activeMembership = $this->companyContext->resolveForRequest(
                $request,
                $user,
                requirePortalEligibleCompany: true,
                allowFallback: true,
            );

            if ($activeMembership instanceof CompanyMembership) {
                $portal = PortalRedirectResolver::PORTAL_EMPLOYER;
                $contextCompanyId = $activeMembership->company_id;
                $contextMembershipId = $activeMembership->getKey();
                $contextRole = $activeMembership->role?->name;
                $roles = $contextRole !== null ? [$contextRole] : [];
                $permissions = $activeMembership->permissionNames();
            } elseif ($isEmployerPath) {
                // Invalid explicit company context on an Employer route must NEVER
                // switch an Employer page into Candidate portal context.
                $portal = PortalRedirectResolver::PORTAL_EMPLOYER;
            } elseif ($hasCandidateProfile) {
                $portal = PortalRedirectResolver::PORTAL_CANDIDATE;
                $contextRole = RoleName::Candidate->value;
                $roles = [RoleName::Candidate->value];
                $permissions = $user->candidateProfile?->permissionNames() ?? [];
            }
        } elseif ($hasCandidateProfile && ! $isEmployerPath) {
            $portal = PortalRedirectResolver::PORTAL_CANDIDATE;
            $contextRole = RoleName::Candidate->value;
            $roles = [RoleName::Candidate->value];
            $permissions = $user->candidateProfile?->permissionNames() ?? [];
        }

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'company_id' => $contextCompanyId,
                'email_verified' => $user->hasVerifiedEmail(),
                'is_super_admin' => false,
                'has_candidate_profile' => $hasCandidateProfile,
                'roles' => $roles,
                'permissions' => $permissions,
            ],
            'active_context' => [
                'portal' => $portal,
                'company_id' => $contextCompanyId,
                'membership_id' => $contextMembershipId,
                'role' => $contextRole,
                'permissions' => $permissions,
            ],
            'memberships' => $eligibleMemberships
                ->map(static fn (CompanyMembership $membership): array => [
                    'id' => $membership->getKey(),
                    'company_id' => $membership->company_id,
                    'company_name' => $membership->company?->name,
                    'company_status' => $membership->company?->status->value,
                    'role' => $membership->role?->name,
                    'job_title' => $membership->job_title,
                ])
                ->values()
                ->all(),
        ];
    }
}
