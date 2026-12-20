<?php

declare(strict_types=1);

use App\Http\Controllers\CandidateDashboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployerDashboardController;
use App\Modules\Identity\Http\Controllers\AuthenticatedSessionController;
use App\Modules\Identity\Http\Controllers\RegisteredUserController;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\PortalRedirectResolver;
use App\Shared\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Two kinds of route live here:
|
|   1. The Inertia application (login, registration, role-scoped portals) -
|      session-authenticated with the `web` guard. The Inertia middleware is
|      applied ONLY to this group so Filament, Livewire and the plain
|      health/export endpoints are untouched.
|   2. Module-owned web routes (the admin waitlist export).
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);

Route::get('/', static function (PortalRedirectResolver $redirects) {
    $user = Auth::guard('web')->user();

    if ($user instanceof User) {
        return redirect()->to($redirects->homeUrl($user) ?? route('dashboard'));
    }

    return redirect()->route('login');
});

// Module web routes. These use normal session auth, not Inertia.
require app_path('Modules/Waitlist/Routes/web.php');

Route::middleware([HandleInertiaRequests::class])->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store']);

        Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
        Route::post('/register/candidate', [RegisteredUserController::class, 'storeCandidate'])
            ->middleware('throttle:5,1')
            ->name('register.candidate');
        Route::post('/register/employer', [RegisteredUserController::class, 'storeEmployer'])
            ->middleware('throttle:5,1')
            ->name('register.employer');
    });

    Route::middleware('auth')->group(function (): void {
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::prefix('candidate')
            ->middleware('portal:'.PortalRedirectResolver::PORTAL_CANDIDATE)
            ->group(function (): void {
                Route::get('/dashboard', CandidateDashboardController::class)->name('candidate.dashboard');
            });

        Route::prefix('employer')
            ->middleware('portal:'.PortalRedirectResolver::PORTAL_EMPLOYER)
            ->group(function (): void {
                Route::get('/dashboard', EmployerDashboardController::class)->name('employer.dashboard');
            });
    });
});
