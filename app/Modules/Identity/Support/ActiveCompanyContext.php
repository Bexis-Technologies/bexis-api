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
 *   NEVER falls back to session state.
 * - Stateless API requests (`/api/*` or requests without a session) NEVER read
 *   the web session's `active_company_id`.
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
     */
    public function resolveForRequest(
        Request $request,
        User $user,
        bool $requirePortalEligibleCompany = false,
    ): ?CompanyMembership {
        // 1) Explicit route parameter `{company}` always takes strict precedence.
        $routeCompany = $request->route('company');
        if ($routeCompany instanceof Company) {
            return $this->verifyMembership($user, $routeCompany->getKey(), $requirePortalEligibleCompany);
        }

        if (is_numeric($routeCompany) && (int) $routeCompany > 0) {
            return $this->verifyMembership($user, (int) $routeCompany, $requirePortalEligibleCompany);
        }

        // 2) Explicit `X-Company-Id` header (used by stateless API clients when
        //    no `{company}` route parameter is present).
        $headerCompanyId = $request->header(self::HEADER_NAME);
        if (is_string($headerCompanyId) && trim($headerCompanyId) !== '') {
            if (! ctype_digit(trim($headerCompanyId)) || (int) trim($headerCompanyId) <= 0) {
                return null;
            }

            return $this->verifyMembership($user, (int) trim($headerCompanyId), $requirePortalEligibleCompany);
        }

        // 3) Stateless API requests must NEVER fall back to web session state.
        if ($request->is('api/*') || ! $request->hasSession()) {
            return null;
        }

        // 4) Web session context: re-verify in DB on every request.
        $sessionCompanyId = $request->session()->get(self::SESSION_KEY);
        if (is_numeric($sessionCompanyId) && (int) $sessionCompanyId > 0) {
            $membership = $this->verifyMembership($user, (int) $sessionCompanyId, $requirePortalEligibleCompany);
            if ($membership !== null) {
                return $membership;
            }

            // Stale, suspended, or removed membership — clear invalid session state.
            $request->session()->forget(self::SESSION_KEY);
        }

        // 5) Deterministic web fallback: first eligible active membership.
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
     * Switch the authenticated web session's active company context after
     * verifying both an active membership and a portal-eligible company status.
     */
    public function switchTo(Request $request, User $user, Company|int $company): CompanyMembership
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;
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

        $companyId = $company instanceof Company ? $company->getKey() : $company;
        $request->session()->put(self::SESSION_KEY, $companyId);
    }

    public function clear(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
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
