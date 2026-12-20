<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Middleware\RoleMiddleware;

/**
 * Wraps Spatie's RoleMiddleware so SuperAdmin bypass behaves consistently
 * across `role:`, `permission:`, and `role_or_permission:` route middleware.
 *
 * Spatie's PermissionMiddleware and RoleOrPermissionMiddleware delegate to
 * `$user->canAny(...)` (which runs IdentityServiceProvider's Gate::before
 * SuperAdmin bypass), whereas RoleMiddleware calls `$user->hasAnyRole(...)`
 * directly. Allowing SuperAdmin through here aligns `role:` without weakening
 * role enforcement for any non-SuperAdmin user.
 */
final class EnsureUserHasRole extends RoleMiddleware
{
    public function handle(Request $request, Closure $next, $role, ?string $guard = null)
    {
        $user = Auth::guard($guard)->user();

        if ($user instanceof User && $user->isSuperAdmin()) {
            return $next($request);
        }

        return parent::handle($request, $next, $role, $guard);
    }
}
