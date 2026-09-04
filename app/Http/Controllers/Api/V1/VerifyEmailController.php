<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\VerifyEmailAction;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyEmailRequest;
use App\Http\Resources\UserResource;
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
