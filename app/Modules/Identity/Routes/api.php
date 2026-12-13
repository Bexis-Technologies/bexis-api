<?php

declare(strict_types=1);

namespace App\Modules\Identity\Routes;

use App\Modules\Identity\Http\Controllers\ForgotPasswordController;
use App\Modules\Identity\Http\Controllers\ResendVerificationCodeController;
use App\Modules\Identity\Http\Controllers\ResetPasswordController;
use App\Modules\Identity\Http\Controllers\VerifyEmailController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Identity module - v1 API routes
|--------------------------------------------------------------------------
|
| Loaded from routes/api.php inside the /api/v1 prefix group. Everything here
| is the public API contract: names, methods, throttles and response shapes
| must be preserved. Session (Inertia) auth routes live in web.php.
|
*/

// Password reset is public - a user who forgot their password cannot be
// authenticated. Throttled per IP. /forgot never reveals whether an email
// exists (it always returns the same 200), so leaving it open is safe.
Route::post('/password/forgot', ForgotPasswordController::class)
    ->middleware('throttle:3,1')
    ->name('password.forgot');

Route::post('/password/reset', ResetPasswordController::class)
    ->middleware('throttle:6,1')
    ->name('password.reset');

Route::middleware('auth:sanctum')->group(function (): void {
    // auth runs first (so throttle can key by the authenticated user), then
    // throttle caps how fast a user may guess codes.
    Route::post('/email/verify', VerifyEmailController::class)
        ->middleware('throttle:6,1')
        ->name('email.verify');

    // One resend per minute per user - this IS the 60-second cooldown, and the
    // 429 carries a Retry-After header the frontend can count down from.
    Route::post('/email/resend', ResendVerificationCodeController::class)
        ->middleware('throttle:1,1')
        ->name('email.resend');
});
