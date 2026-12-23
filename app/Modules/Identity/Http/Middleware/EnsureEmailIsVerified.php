<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\UnauthorizedException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates protected operational routes behind a verified email address.
 *
 * Replaces Laravel's default `verified` middleware so unverified web requests
 * fail cleanly with HTTP 403 instead of attempting to redirect to a
 * `verification.notice` UI route that does not exist in this backend-only
 * foundation, while JSON/API requests receive the standard ApiResponse 403
 * envelope.
 *
 * Intentionally opt-in (`verified` middleware alias) so registration, login,
 * logout, password reset, email verification/resend, and onboarding/dashboard
 * entry points remain accessible to unverified accounts.
 *
 * Super Admins bypass this check as platform operators.
 */
final class EnsureEmailIsVerified
{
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

        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            if ($request->expectsJson()) {
                throw new UnauthorizedException('access this resource without verifying your email address');
            }

            abort(Response::HTTP_FORBIDDEN, 'Your email address is not verified.');
        }

        return $next($request);
    }
}
