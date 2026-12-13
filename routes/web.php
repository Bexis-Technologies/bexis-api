<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\AuthenticatedSessionController;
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
|   1. The Inertia application (login, dashboard) - session-authenticated with
|      the `web` guard. The Inertia middleware is applied ONLY to this group so
|      Filament, Livewire and the plain health/export endpoints are untouched.
|   2. Module-owned web routes (the admin waitlist export).
|
*/

Route::get('/health', fn () => ['status' => 'ok', 'timestamp' => now()->toIso8601String()]);

Route::get('/', fn () => redirect()->route(Auth::check() ? 'dashboard' : 'login'));

// Module web routes. These use normal session auth, not Inertia.
require app_path('Modules/Waitlist/Routes/web.php');

Route::middleware([HandleInertiaRequests::class])->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store']);
    });

    Route::middleware('auth')->group(function (): void {
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
    });
});
