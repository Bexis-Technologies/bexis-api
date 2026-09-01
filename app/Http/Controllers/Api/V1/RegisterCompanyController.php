<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Company\Actions\RegisterCompanyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\UserResource;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/v1/register — public company + owner registration.
 *
 * Thin by design: the RegisterCompanyRequest has already validated the input
 * (a failure never reaches here), the Action performs the work in one
 * transaction, and this method only shapes the HTTP response.
 */
final class RegisterCompanyController extends Controller
{
    public function __construct(
        private readonly RegisterCompanyAction $action,
    ) {}

    public function __invoke(RegisterCompanyRequest $request): JsonResponse
    {
        $result = $this->action->execute($request->toDto());

        return ApiResponse::success(
            [
                'token' => $result->token,
                'user' => new UserResource($result->owner),
                'company' => new CompanyResource($result->company),
            ],
            'Company registered successfully.',
            Response::HTTP_CREATED,
        );
    }
}
