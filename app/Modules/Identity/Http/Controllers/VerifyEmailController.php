<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\VerifyEmailAction;
use App\Modules\Identity\Http\Requests\VerifyEmailRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/email/verify — confirm the authenticated user's email via code.
 *
 * Thin by design: auth:sanctum has already identified the user, the Form
 * Request has validated the code's shape, the Action does the work (and throws
 * 422 on a bad code), and this method only shapes the success response.
 */
final class VerifyEmailController extends Controller
{
    public function __construct(
        private readonly VerifyEmailAction $action,
    ) {}

    public function __invoke(VerifyEmailRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user = $this->action->execute($user, $request->toDto());

        return ApiResponse::success(
            ['user' => new UserResource($user)],
            'Email verified successfully.',
        );
    }
}
