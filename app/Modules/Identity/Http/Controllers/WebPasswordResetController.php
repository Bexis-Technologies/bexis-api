<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ResetPassword;
use App\Modules\Identity\Actions\SendPasswordResetLink;
use App\Modules\Identity\Http\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Http\Requests\ResetPasswordRequest;
use App\Shared\Exceptions\InvalidResetTokenException;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Backend-only web session endpoints for password reset:
 *   - POST /forgot-password (`password.email`)
 *   - POST /reset-password  (`password.update`)
 *
 * Delegates directly to the same SendPasswordResetLink and ResetPassword
 * Actions used by `/api/v1/password/*` so token generation, expiry,
 * enumeration protection, Sanctum revocation, session invalidation, and
 * remember-token rotation stay in one place.
 */
final class WebPasswordResetController extends Controller
{
    public function __construct(
        private readonly SendPasswordResetLink $sendResetLink,
        private readonly ResetPassword $resetPassword,
    ) {}

    public function sendResetLink(ForgotPasswordRequest $request): JsonResponse|RedirectResponse
    {
        $this->sendResetLink->execute($request->toDto()->email);

        $message = 'If an account exists for that email, a password reset link has been sent.';

        if ($request->expectsJson()) {
            return ApiResponse::success(null, $message);
        }

        return back()->with('status', $message);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse|RedirectResponse
    {
        try {
            $this->resetPassword->execute($request->toDto());
        } catch (InvalidResetTokenException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => [$exception->getUserMessage()],
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->regenerateToken();
        }

        $message = 'Your password has been reset. You can now log in with your new password.';

        if ($request->expectsJson()) {
            return ApiResponse::success(null, $message);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
