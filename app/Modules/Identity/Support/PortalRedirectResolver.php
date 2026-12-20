<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Single source of truth for portal eligibility, portal access checks, and
 * role-aware post-authentication redirect destinations.
 *
 * Keeps Candidate, Employer, and SuperAdmin routing logic in one place so
 * controllers, route closures, and middleware never duplicate role checks.
 */
final class PortalRedirectResolver
{
    public const string PORTAL_CANDIDATE = 'candidate';

    public const string PORTAL_EMPLOYER = 'employer';

    /**
     * Returns null when the account is active and eligible to sign in, or a
     * safe user-facing reason when the account must be rejected.
     */
    public function rejectionReason(User $user): ?string
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        if ($user->isCandidate()) {
            if ($user->company_id !== null) {
                return 'Your account configuration is invalid. Please contact support.';
            }

            return null;
        }

        if ($user->isCompanyMember()) {
            $company = $user->company;

            if ($company === null) {
                return 'Your account is not associated with a valid company. Please contact support.';
            }

            return match ($company->status) {
                CompanyStatus::Pending, CompanyStatus::Active => null,
                CompanyStatus::Suspended => 'Your company account is currently suspended. Please contact support.',
                CompanyStatus::Rejected => 'Your company application was not approved. Please contact support.',
            };
        }

        return 'Your account does not have an active portal role. Please contact support.';
    }

    /**
     * Resolves the default post-login URL for an eligible user, or null if the
     * account is inactive/unsupported.
     */
    public function homeUrl(User $user): ?string
    {
        if ($this->rejectionReason($user) !== null) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            return '/admin';
        }

        if ($user->isCandidate()) {
            return route('candidate.dashboard');
        }

        if ($user->isCompanyMember()) {
            return route('employer.dashboard');
        }

        return null;
    }

    /**
     * Whether the user is allowed to enter the requested portal surface.
     *
     * SuperAdmin retains blanket access across both portals.
     */
    public function canAccessPortal(User $user, string $portal): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($this->rejectionReason($user) !== null) {
            return false;
        }

        return match ($portal) {
            self::PORTAL_CANDIDATE => $user->isCandidate() && $user->company_id === null,
            self::PORTAL_EMPLOYER => $user->isCompanyMember(),
            default => false,
        };
    }

    /**
     * Redirects to a previously intended URL only if it belongs to a portal the
     * user is permitted to access; otherwise redirects to their role dashboard.
     */
    public function intendedRedirect(Request $request, User $user): RedirectResponse
    {
        $fallback = $this->homeUrl($user) ?? route('login');
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $this->isIntendedUrlAllowedForUser($intended, $user)) {
            return redirect()->to($intended);
        }

        return redirect()->to($fallback);
    }

    private function isIntendedUrlAllowedForUser(string $url, User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');

        if (str_starts_with($path, '/admin')) {
            return false;
        }

        if ($user->isCandidate()) {
            return str_starts_with($path, '/candidate');
        }

        if ($user->isCompanyMember()) {
            return str_starts_with($path, '/employer');
        }

        return false;
    }
}
