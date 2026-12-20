<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\PortalRedirectResolver;
use App\Shared\Exceptions\UnauthorizedException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces strict portal separation (`portal:candidate` vs `portal:employer`)
 * using PortalRedirectResolver so role and company-membership checks are never
 * duplicated across controllers.
 */
final class EnsurePortalAccess
{
    public function __construct(
        private readonly PortalRedirectResolver $resolver,
    ) {}

    /**
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException('Unauthenticated.');
        }

        if (! $this->resolver->canAccessPortal($user, $portal)) {
            $message = 'You do not have access to this portal.';

            if ($request->expectsJson()) {
                throw new UnauthorizedException($message);
            }

            abort(Response::HTTP_FORBIDDEN, $message);
        }

        return $next($request);
    }
}
