<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Company\Enums\CompanyStatus;
use App\Modules\Company\Models\Company;
use App\Modules\Identity\Models\CompanyMembership;
use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\UnauthorizedException;
use Illuminate\Http\Request;

/**
 * Resolves the target company membership for a request and manages the web
 * session's selected active company (`active_company_id`).
 *
 * Security invariants:
 * - Active company context is navigation state, NEVER an authorization grant.
 * - Whenever a request explicitly targets a company (route `{company}` param
 *   or `X-Company-Id` header), resolution strictly targets THAT company and
 *   NEVER falls back to headers, session state, or another company.
 * - Invalid, zero, negative, decimal, scientific-notation, or non-numeric IDs
 *   fail closed immediately without mutating session state.
 * - Stateless API requests (`/api/*` or requests without a session) NEVER read
 *   the web session's `active_company_id`.
 * - Authorization middleware (`company.active`, `company.permission`,
 *   `company.role`) MUST call `resolveForRequest(..., allowFallback: false)`
 *   (the default) so stale, suspended, or missing session context fails closed
 *   without silently pivoting to another company or mutating `active_company_id`.
 * - Portal navigation (`EmployerDashboardController`, `HandleInertiaRequests`)
 *   may pass `allowFallback: true` strictly for UI workspace selection.
 * - Every resolution independently verifies an active `CompanyMembership` row
 *   in the database.
 */
final class ActiveCompanyContext
{
    public const string SESSION_KEY = 'active_company_id';

    public const string HEADER_NAME = 'X-Company-Id';

    /**
     * Resolve the verified active `CompanyMembership` for the incoming request.
     *
     * @param  bool  $requirePortalEligibleCompany  When true (portal navigation),
     *                                              only Pending/Active companies qualify.
     * @param  bool  $allowFallback  When false (default, required for authorization),
     *                               never falls back to another company or mutates
     *                               session state on invalid/stale context.
     */
    public function resolveForRequest(
        Request $request,
        User $user,
        bool $requirePortalEligibleCompany = false,
        bool $allowFallback = false,
    ): ?CompanyMembership {
        // 1) Explicit route parameter `{company}` is always authoritative.
        //    Invalid or malformed values fail closed with zero fallthrough.
        $route = $request->route();
        if ($route !== null && $route->hasParameter('company')) {
            $routeCompany = $route->parameter('company');

            if ($routeCompany instanceof Company) {
                return $this->verifyMembership($user, (int) $routeCompany->getKey(), $requirePortalEligibleCompany);
            }

            $routeCompanyId = $this->parseStrictPositiveInt($routeCompany);
            if ($routeCompanyId === null) {
                return null;
            }

            return $this->verifyMembership($user, $routeCompanyId, $requirePortalEligibleCompany);
        }

        // 2) Explicit `X-Company-Id` header (authoritative when present;
        //    duplicate or invalid values fail closed without falling back to session).
        if ($request->headers->has(self::HEADER_NAME)) {
            $headerValues = $request->headers->all(self::HEADER_NAME);
            if (count($headerValues) !== 1) {
                return null;
            }

            $headerCompanyId = $this->parseStrictPositiveInt($headerValues[0]);
            if ($headerCompanyId === null) {
                return null;
            }

            return $this->verifyMembership($user, $headerCompanyId, $requirePortalEligibleCompany);
        }

        // 3) Stateless API requests must NEVER fall back to web session state.
        if ($request->is('api/*') || ! $request->hasSession()) {
            return null;
        }

        // 4) Web session context: strictly validate and re-verify in DB.
        if ($request->session()->has(self::SESSION_KEY)) {
            $sessionCompanyId = $this->parseStrictPositiveInt($request->session()->get(self::SESSION_KEY));
            if ($sessionCompanyId !== null) {
                $membership = $this->verifyMembership($user, $sessionCompanyId, $requirePortalEligibleCompany);
                if ($membership !== null) {
                    return $membership;
                }
            }

            // Fail closed on authorization paths without mutating active_company_id.
            if (! $allowFallback) {
                return null;
            }

            // Navigation-only recovery: clear stale/ineligible session selection.
            $request->session()->forget(self::SESSION_KEY);
        }

        if (! $allowFallback) {
            return null;
        }

        // 5) Deterministic navigation-only fallback: first eligible active membership.
        $fallback = $requirePortalEligibleCompany
            ? $user->eligibleCompanyMemberships()->first()
            : $user->activeMemberships()->with(['role', 'company'])->orderBy('id')->first();

        if ($fallback instanceof CompanyMembership) {
            $request->session()->put(self::SESSION_KEY, $fallback->company_id);

            return $fallback;
        }

        return null;
    }

    /**
     * Initialize the web session's active company to the user's first eligible
     * membership (used after login so subsequent protected web requests have
     * an explicit company context without relying on authorization fallback).
     */
    public function initializeForSession(Request $request, User $user): ?CompanyMembership
    {
        if (! $request->hasSession() || $user->isSuperAdmin()) {
            return null;
        }

        $membership = $user->eligibleCompanyMemberships()->first();

        if ($membership instanceof CompanyMembership) {
            $request->session()->put(self::SESSION_KEY, $membership->company_id);

            return $membership;
        }

        $request->session()->forget(self::SESSION_KEY);

        return null;
    }

    /**
     * Switch the authenticated web session's active company context after
     * verifying both an active membership and a portal-eligible company status.
     */
    public function switchTo(Request $request, User $user, Company|int $company): CompanyMembership
    {
        $companyId = $company instanceof Company ? (int) $company->getKey() : $company;
        if ($companyId <= 0) {
            throw new UnauthorizedException('switch to this company workspace');
        }

        $membership = $this->verifyMembership($user, $companyId, requirePortalEligibleCompany: true);

        if ($membership === null) {
            throw new UnauthorizedException('switch to this company workspace');
        }

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $membership->company_id);
        }

        return $membership;
    }

    public function setInSession(Request $request, Company|int $company): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $companyId = $company instanceof Company ? (int) $company->getKey() : $company;
        if ($companyId <= 0) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, $companyId);
    }

    public function clear(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * Parses a strict positive integer ID, rejecting zero, negative numbers,
     * floats, scientific notation, whitespace-only strings, leading-zero
     * octal-like strings, arrays, booleans, and non-numeric values.
     */
    private function parseStrictPositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || ! ctype_digit($trimmed)) {
            return null;
        }

        // Reject leading zeros (e.g. "00", "01") and integer overflows.
        if (str_starts_with($trimmed, '0')) {
            return null;
        }

        $parsed = filter_var($trimmed, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $parsed === false ? null : (int) $parsed;
    }

    private function verifyMembership(
        User $user,
        int $companyId,
        bool $requirePortalEligibleCompany,
    ): ?CompanyMembership {
        $membership = $user->activeMembershipFor($companyId);

        if ($membership === null) {
            return null;
        }

        $company = $membership->company;
        if ($company === null) {
            return null;
        }

        if ($requirePortalEligibleCompany && ! in_array($company->status, [CompanyStatus::Pending, CompanyStatus::Active], true)) {
            return null;
        }

        return $membership;
    }
}
