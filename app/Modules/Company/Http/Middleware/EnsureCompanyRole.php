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
 * Enforces company-scoped role checks (`company.role:role1|role2`) strictly
 * against the user's active `CompanyMembership` for the target company.
 *
 * Super Admins bypass this check as platform operators.
 */
final class EnsureCompanyRole
{
    public function __construct(
        private readonly ActiveCompanyContext $context,
    ) {}

    /**
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next, string $roles): Response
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

        $allowedRoles = array_values(array_filter(
            array_map('trim', explode('|', $roles)),
            static fn (string $value): bool => $value !== '',
        ));

        if ($membership->hasAnyRole($allowedRoles)) {
            return $next($request);
        }

        return $this->deny($request, 'You do not have the required role in this company.');
    }

    private function deny(Request $request, string $message): never
    {
        if ($request->expectsJson()) {
            throw new UnauthorizedException($message);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
