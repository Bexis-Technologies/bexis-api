<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\SendPasswordResetLink;
use App\Modules\Identity\Http\Requests\ForgotPasswordRequest;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/password/forgot — public.
 *
 * Always returns the SAME generic 200, whether or not the email belongs to an
 * account. The Action either sends a link or silently does nothing; this
 * endpoint must never reveal which, or it becomes a user-enumeration oracle.
 */
final class ForgotPasswordController extends Controller
{
    public function __construct(
        private readonly SendPasswordResetLink $action,
    ) {}

    public function __invoke(ForgotPasswordRequest $request): JsonResponse
    {
        $this->action->execute($request->toDto()->email);

        return ApiResponse::success(
            null,
            'If an account exists for that email, a password reset link has been sent.',
        );
    }
}
