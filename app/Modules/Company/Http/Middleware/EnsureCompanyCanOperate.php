<?php

declare(strict_types=1);

namespace App\Modules\Company\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\UnauthorizedException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates operational recruitment routes behind CompanyStatus::Active.
 *
 * Intentionally opt-in (`company.active` middleware alias) so authentication,
 * email verification, password reset, onboarding, company profile/settings
 * completion, billing management, account management, and Filament /admin
 * remain accessible when a company is Pending or Suspended.
 *
 * Super Admins bypass this check as platform operators. Candidates and users
 * without an active company are rejected with 403.
 */
final class EnsureCompanyCanOperate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->deny($request, 'Authentication is required for this action.');
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        if ($user->isCandidate() || $user->company_id === null) {
            return $this->deny($request, 'An active company account is required for this action.');
        }

        $company = $user->company;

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
