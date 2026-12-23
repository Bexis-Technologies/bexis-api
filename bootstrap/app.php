<?php

use App\Modules\Company\Http\Middleware\EnsureCompanyCanOperate;
use App\Modules\Company\Http\Middleware\EnsureCompanyPermission;
use App\Modules\Company\Http\Middleware\EnsureCompanyRole;
use App\Modules\Identity\Http\Middleware\EnsureEmailIsVerified;
use App\Modules\Identity\Http\Middleware\EnsurePortalAccess;
use App\Modules\Identity\Http\Middleware\EnsureUserHasRole;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\PortalRedirectResolver;
use App\Shared\Exceptions\AppException;
use App\Shared\Exceptions\EmailAlreadyVerifiedException;
use App\Shared\Exceptions\InvalidResetTokenException;
use App\Shared\Exceptions\InvalidVerificationCodeException;
use App\Shared\Exceptions\NotFoundException;
use App\Shared\Exceptions\TooManyVerificationAttemptsException;
use App\Shared\Exceptions\UnauthorizedException;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\Middleware\ForceJsonResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession as SanctumAuthenticateSession;
use Spatie\Permission\Exceptions\UnauthorizedException as SpatieUnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Use Sanctum's AuthenticateSession on web routes so password-hash
        // session invalidation works across all session drivers (database,
        // file, cookie, redis, array) without failing on Sanctum RequestGuard.
        $middleware->web(append: [
            SanctumAuthenticateSession::class,
        ]);

        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'company.active' => EnsureCompanyCanOperate::class,
            'company.permission' => EnsureCompanyPermission::class,
            'company.role' => EnsureCompanyRole::class,
            'portal' => EnsurePortalAccess::class,
            'verified' => EnsureEmailIsVerified::class,
        ]);

        $middleware->redirectUsersTo(static function (Request $request): string {
            $user = $request->user();

            if ($user instanceof User) {
                return app(PortalRedirectResolver::class)->homeUrl($user) ?? route('dashboard');
            }

            return route('dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Render AppExceptions as structured JSON
        $exceptions->render(function (AppException $e, Request $request) {
            if ($request->expectsJson()) {
                $status = match (true) {
                    $e instanceof NotFoundException => 404,
                    $e instanceof UnauthorizedException => 403,
                    $e instanceof InvalidVerificationCodeException => 422,
                    $e instanceof EmailAlreadyVerifiedException => 422,
                    $e instanceof InvalidResetTokenException => 422,
                    $e instanceof TooManyVerificationAttemptsException => 429,
                    default => 500,
                };

                return ApiResponse::error($e->getUserMessage(), $status);
            }
        });

        // Render Spatie role/permission denials with the standard ApiResponse envelope
        $exceptions->render(function (SpatieUnauthorizedException $e, Request $request) {
            if ($request->expectsJson()) {
                return ApiResponse::error($e->getMessage(), $e->getStatusCode());
            }
        });

        // Render invalid/expired signed verification links with the standard ApiResponse envelope on JSON
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->expectsJson()) {
                return ApiResponse::error('This verification link is invalid or has expired.', 403);
            }
        });
    })->create();
