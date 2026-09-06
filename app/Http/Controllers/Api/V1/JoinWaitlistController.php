<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Waitlist\Actions\JoinWaitlist;
use App\Http\Controllers\Controller;
use App\Http\Requests\JoinWaitlistRequest;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/waitlist — public.
 *
 * Validates the signup, hands the DTO to the Action (which stores the entry and
 * sends the Mailgun confirmation), and returns a generic success. Repeat submits
 * are idempotent, so this always looks the same to the caller.
 */
final class JoinWaitlistController extends Controller
{
    public function __construct(
        private readonly JoinWaitlist $action,
    ) {}

    public function __invoke(JoinWaitlistRequest $request): JsonResponse
    {
        $this->action->execute($request->toDto());

        return ApiResponse::success(
            null,
            "Thanks, " . $request->toDto()->name . ". We'll reach out to " . $request->toDto()->email . " when it's your turn.",
            Response::HTTP_CREATED,
        );
    }
}