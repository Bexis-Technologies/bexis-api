<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\JoinWaitlistController;
use App\Http\Controllers\Api\V1\ForgotPasswordController;
use App\Http\Controllers\Api\V1\RegisterCompanyController;
use App\Http\Controllers\Api\V1\ResendVerificationCodeController;
use App\Http\Controllers\Api\V1\ResetPasswordController;
use App\Http\Controllers\Api\V1\VerifyEmailController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| v1 Authentication & Registration
|--------------------------------------------------------------------------
|
| Loaded from routes/api.php inside the `v1` prefix group, so every path here
| is served under /api/v1. Registration is public (abuse bounded by rate
| limiting); email verification requires a Sanctum bearer token, because it
| acts on the authenticated user.
|
*/

Route::post('/register', RegisterCompanyController::class)
    ->middleware('throttle:5,1') // 5 requests per minute, keyed by IP for guests
    ->name('register');

// Password reset is public — a user who forgot their password cannot be
// authenticated. Throttled per IP. /forgot never reveals whether an email
// exists (it always returns the same 200), so leaving it open is safe.
Route::post('/password/forgot', ForgotPasswordController::class)
    ->middleware('throttle:3,1') // a couple of retries a minute is plenty
    ->name('password.forgot');

Route::post('/password/reset', ResetPasswordController::class)
    ->middleware('throttle:6,1') // a token guesser gets nowhere against 256-bit entropy
    ->name('password.reset');

Route::middleware('auth:sanctum')->group(function (): void {
    // auth runs first (so throttle can key by the authenticated user), then
    // throttle caps how fast a user may guess codes.
    Route::post('/email/verify', VerifyEmailController::class)
        ->middleware('throttle:6,1')
        ->name('email.verify');

    // One resend per minute per user — this IS the 60-second cooldown, and the
    // 429 carries a Retry-After header the frontend can count down from.
    Route::post('/email/resend', ResendVerificationCodeController::class)
        ->middleware('throttle:1,1')
        ->name('email.resend');

});

    Route::post('/waitlist', JoinWaitlistController::class)
        ->middleware('throttle:5,1') // 5 requests per minute, keyed by IP for guests
        ->name('waitlist.join');
