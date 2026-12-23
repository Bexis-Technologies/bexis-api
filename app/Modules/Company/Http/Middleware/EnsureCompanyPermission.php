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
 * Enforces company-scoped permission checks (`company.permission:perm1|perm2`)
 * strictly against the user's active `CompanyMembership` for the target company.
 *
 * Unlike global Spatie `permission:` middleware, holding a permission in
 * Company A never satisfies this check when acting on Company B.
 *
 * Super Admins bypass this check as platform operators.
 */
final class EnsureCompanyPermission
{
    public function __construct(
        private readonly ActiveCompanyContext $context,
    ) {}

    /**
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next, string $permissions): Response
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

        $requiredPermissions = array_values(array_filter(
            array_map('trim', explode('|', $permissions)),
            static fn (string $value): bool => $value !== '',
        ));

        foreach ($requiredPermissions as $permission) {
            if ($membership->hasPermission($permission)) {
                return $next($request);
            }
        }

        return $this->deny($request, 'You do not have the required permission in this company.');
    }

    private function deny(Request $request, string $message): never
    {
        if ($request->expectsJson()) {
            throw new UnauthorizedException($message);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
