<?php

declare(strict_types=1);

namespace App\Modules\Company\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Company\Actions\RegisterCompanyAction;
use App\Modules\Company\Http\Requests\RegisterCompanyRequest;
use App\Modules\Company\Http\Resources\CompanyResource;
use App\Modules\Identity\Http\Resources\UserResource;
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
