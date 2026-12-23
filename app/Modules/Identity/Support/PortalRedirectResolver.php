<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Identity\Enums\CandidateProfileStatus;
use App\Modules\Identity\Enums\MembershipStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Single source of truth for portal eligibility, portal access checks, and
 * safe role-aware post-authentication redirect destinations.
 *
 * Supports "one person, one account, multiple independent professional
 * relationships":
 * - A user may hold an independent CandidateProfile AND any number of
 *   CompanyMembership records simultaneously.
 * - Suspending/removing one company membership (or suspending one company)
 *   never blocks login or access to other active companies or the Candidate
 *   portal.
 * - SuperAdmin remains a platform-level role with blanket portal access.
 */
final class PortalRedirectResolver
{
    public const string PORTAL_CANDIDATE = 'candidate';

    public const string PORTAL_EMPLOYER = 'employer';

    /**
     * Returns null when the account has at least one eligible portal surface,
     * or a safe user-facing reason when the account has zero accessible portals.
     */
    public function rejectionReason(User $user): ?string
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        if ($user->hasActiveCandidateProfile() || $user->hasEligibleCompanyMembership()) {
            return null;
        }

        // User has no accessible portal — determine the most accurate reason.
        $activeMemberships = $user->activeMemberships()->with('company')->get();

        if ($activeMemberships->isNotEmpty()) {
            $statuses = $activeMemberships
                ->map(static fn ($membership): ?CompanyStatus => $membership->company?->status)
                ->filter()
                ->all();

            if (in_array(CompanyStatus::Suspended, $statuses, true)) {
                return 'Your company account is currently suspended. Please contact support.';
            }

            if (in_array(CompanyStatus::Rejected, $statuses, true)) {
                return 'Your company application was not approved. Please contact support.';
            }

            return 'Your account is not associated with a valid company. Please contact support.';
        }

        if ($user->memberships()->where('status', MembershipStatus::Suspended->value)->exists()) {
            return 'Your company membership is currently suspended. Please contact support.';
        }

        if ($user->candidateProfile()->where('status', CandidateProfileStatus::Suspended->value)->exists()) {
            return 'Your candidate profile is currently suspended. Please contact support.';
        }

        return 'Your account does not have an active portal role. Please contact support.';
    }

    /**
     * Resolves the default post-login URL for an eligible user, or null if the
     * account has no accessible portal.
     */
    public function homeUrl(User $user): ?string
    {
        if ($this->rejectionReason($user) !== null) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            return '/admin';
        }

        if ($user->hasEligibleCompanyMembership()) {
            return route('employer.dashboard');
        }

        if ($user->hasActiveCandidateProfile()) {
            return route('candidate.dashboard');
        }

        return null;
    }

    /**
     * Whether the user is allowed to enter the requested portal surface.
     *
     * Dual-identity users (CandidateProfile + eligible CompanyMembership) can
     * enter both portals independently. SuperAdmin retains blanket access.
     */
    public function canAccessPortal(User $user, string $portal): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return match ($portal) {
            self::PORTAL_CANDIDATE => $user->hasActiveCandidateProfile(),
            self::PORTAL_EMPLOYER => $user->hasEligibleCompanyMembership(),
            default => false,
        };
    }

    /**
     * Redirects to a previously intended URL only if it validates as a safe
     * local path within a portal the user is permitted to access; otherwise
     * redirects to their default portal home. Never redirects to an untrusted raw URL.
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

        if ($this->matchesPathPrefix($path, '/email/verify')) {
            return $this->rejectionReason($user) === null;
        }

        if ($this->matchesPathPrefix($path, '/candidate')) {
            return $user->hasActiveCandidateProfile();
        }

        if ($this->matchesPathPrefix($path, '/employer')) {
            return $user->hasEligibleCompanyMembership();
        }

        return false;
    }

    private function matchesPathPrefix(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
}
