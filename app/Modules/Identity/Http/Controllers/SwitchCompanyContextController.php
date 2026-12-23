<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\SwitchCompanyContextRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use App\Shared\Exceptions\UnauthorizedException;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend-only endpoint (`POST /employer/context`) for switching the
 * authenticated web session's active company workspace.
 *
 * Validates that the user holds an active CompanyMembership in the target
 * company and that the company status permits Employer portal access.
 */
final class SwitchCompanyContextController extends Controller
{
    public function __construct(
        private readonly ActiveCompanyContext $context,
    ) {}

    public function __invoke(SwitchCompanyContextRequest $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $membership = $this->context->switchTo($request, $user, $request->companyId());
        } catch (UnauthorizedException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            abort(Response::HTTP_FORBIDDEN, $exception->getUserMessage());
        }

        if ($request->expectsJson()) {
            return ApiResponse::success(
                [
                    'active_company_id' => $membership->company_id,
                    'membership_id' => $membership->getKey(),
                    'role' => $membership->role?->name,
                ],
                'Switched active company workspace.',
            );
        }

        return redirect()
            ->route('employer.dashboard')
            ->with('status', 'Switched active company workspace.');
    }
}
