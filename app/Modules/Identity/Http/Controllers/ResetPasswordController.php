<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ResetPassword;
use App\Modules\Identity\Http\Requests\ResetPasswordRequest;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/password/reset — public.
 *
 * The Action validates the emailed token, sets the new password, and revokes
 * existing sessions; a bad or expired token throws InvalidResetTokenException
 * (→ 422). On success we return a plain confirmation — the user then logs in
 * fresh with their new password.
 */
final class ResetPasswordController extends Controller
{
    public function __construct(
        private readonly ResetPassword $action,
    ) {}

    public function __invoke(ResetPasswordRequest $request): JsonResponse
    {
        $this->action->execute($request->toDto());

        return ApiResponse::success(
            null,
            'Your password has been reset. You can now log in with your new password.',
        );
    }
}
