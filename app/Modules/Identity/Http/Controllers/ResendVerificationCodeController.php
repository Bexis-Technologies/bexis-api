<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ResendEmailVerificationCode;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/email/resend — reissue a verification code to the authenticated
 * user (the "Resend code" button).
 *
 * No request body: the user comes from auth:sanctum. The 60s cooldown is the
 * route's throttle:1,1 middleware; this method only triggers the resend and
 * shapes the response.
 */
final class ResendVerificationCodeController extends Controller
{
    public function __construct(
        private readonly ResendEmailVerificationCode $action,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->action->execute($user);

        return ApiResponse::success(
            ['user' => new UserResource($user)],
            'A new verification code has been sent to your email.',
        );
    }
}
