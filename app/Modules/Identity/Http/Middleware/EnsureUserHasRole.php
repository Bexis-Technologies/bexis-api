<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Middleware\RoleMiddleware;

/**
 * Platform-role-only middleware (`role:super_admin`) wrapping Spatie's
 * RoleMiddleware so SuperAdmin access works consistently on platform routes.
 *
 * IMPORTANT: Do NOT use `role:` for company staff roles (`company_owner`,
 * `administrator`, `hr_manager`, `recruiter`). Company roles live on
 * `company_memberships.role_id` and MUST be enforced per company via
 * `company.role:` or `company.permission:`.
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
