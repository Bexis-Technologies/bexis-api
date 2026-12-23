<?php

declare(strict_types=1);

namespace App\Modules\Company\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use App\Shared\Exceptions\UnauthorizedException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates operational recruitment routes behind BOTH an active CompanyMembership
 * for the target company AND CompanyStatus::Active.
 *
 * Intentionally opt-in (`company.active` middleware alias) so authentication,
 * email verification, password reset, onboarding, company profile/settings
 * completion, billing management, account management, Candidate portal, and
 * Filament /admin remain accessible when a company is Pending or Suspended.
 *
 * Unauthenticated requests raise AuthenticationException (401 JSON / login
 * redirect on web). Super Admins bypass this check as platform operators;
 * non-members, suspended/removed memberships, and non-Active companies are
 * rejected with 403.
 */
final class EnsureCompanyCanOperate
{
    public function __construct(
        private readonly ActiveCompanyContext $context,
    ) {}

    /**
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException('Unauthenticated.');
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $membership = $this->context->resolveForRequest($request, $user);

        if ($membership === null) {
            return $this->deny($request, 'An active company membership is required for this action.');
        }

        $company = $membership->company;

        if ($company === null || ! $company->canOperate()) {
            return $this->deny($request, 'Your company must be verified and active to perform this action.');
        }

        return $next($request);
    }

    private function deny(Request $request, string $message): never
    {
        if ($request->expectsJson()) {
            throw new UnauthorizedException($message);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
