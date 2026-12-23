<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Identity\Enums\RoleName;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Single source of truth for portal eligibility, portal access checks, and
 * safe role-aware post-authentication redirect destinations.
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

        $hasCompanyRole = $user->hasAnyRole(
            array_map(static fn (RoleName $role): string => $role->value, RoleName::companyRoles())
        );

        if ($user->isCandidate()) {
            if ($user->company_id !== null || $hasCompanyRole) {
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
     * Redirects to a previously intended URL only if it validates as a safe
     * local path within a portal the user is permitted to access; otherwise
     * redirects to their role dashboard. Never redirects to an untrusted raw URL.
     */
    public function intendedRedirect(Request $request, User $user): RedirectResponse
    {
        $fallback = $this->homeUrl($user) ?? route('login');
        $intended = $request->session()->pull('url.intended');

        $safeDestination = is_string($intended)
            ? $this->extractSafeLocalDestination($request, $intended, $user)
            : null;

        return redirect()->to($safeDestination ?? $fallback);
    }

    private function extractSafeLocalDestination(Request $request, string $url, User $user): ?string
    {
        if ($url === '' || str_starts_with($url, '//') || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (isset($parts['scheme'])) {
            $scheme = strtolower($parts['scheme']);

            if (! in_array($scheme, ['http', 'https'], true) || ! isset($parts['host'])) {
                return null;
            }
        }

        if (isset($parts['host'])) {
            if (strtolower($parts['host']) !== strtolower($request->getHost())) {
                return null;
            }

            if (isset($parts['port']) && (int) $parts['port'] !== (int) $request->getPort()) {
                return null;
            }
        } elseif (! str_starts_with($url, '/')) {
            return null;
        }

        $path = $parts['path'] ?? '';

        if ($path === '' || ! str_starts_with($path, '/') || str_contains($path, '//')) {
            return null;
        }

        if ($this->hasUnsafePathSegments($path)) {
            return null;
        }

        if (! $this->isPathAllowedForUser($path, $user)) {
            return null;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return $path.$query;
    }

    private function hasUnsafePathSegments(string $path): bool
    {
        $decoded = rawurldecode($path);

        if (str_contains($decoded, '//') || preg_match('/[\x00-\x1F\x7F\\\\]/', $decoded) === 1) {
            return true;
        }

        foreach ([$path, $decoded] as $candidate) {
            foreach (explode('/', $candidate) as $segment) {
                if ($segment === '.' || $segment === '..') {
                    return true;
                }
            }
        }

        return false;
    }

    private function isPathAllowedForUser(string $path, User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return $this->matchesPathPrefix($path, '/admin')
                || $this->matchesPathPrefix($path, '/candidate')
                || $this->matchesPathPrefix($path, '/employer')
                || $this->matchesPathPrefix($path, '/email/verify');
        }

        if ($this->matchesPathPrefix($path, '/admin')) {
            return false;
        }

        if ($user->isCandidate()) {
            return $this->matchesPathPrefix($path, '/candidate')
                || $this->matchesPathPrefix($path, '/email/verify');
        }

        if ($user->isCompanyMember()) {
            return $this->matchesPathPrefix($path, '/employer')
                || $this->matchesPathPrefix($path, '/email/verify');
        }

        return false;
    }

    private function matchesPathPrefix(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
}
