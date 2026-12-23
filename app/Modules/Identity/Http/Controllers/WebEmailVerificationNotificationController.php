<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ResendEmailVerificationCode;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\PortalRedirectResolver;
use App\Shared\Exceptions\EmailAlreadyVerifiedException;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * POST /email/verification-notification (`verification.send`) — reissues the
 * verification code and signed link for a session-authenticated user.
 */
final class WebEmailVerificationNotificationController extends Controller
{
    public function __construct(
        private readonly ResendEmailVerificationCode $action,
        private readonly PortalRedirectResolver $redirects,
    ) {}

    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->action->execute($user);
        } catch (EmailAlreadyVerifiedException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return redirect()->to($this->redirects->homeUrl($user) ?? route('dashboard'));
        }

        $message = 'A new verification code has been sent to your email.';

        if ($request->expectsJson()) {
            return ApiResponse::success(['user' => new UserResource($user)], $message);
        }

        return back()->with('status', $message);
    }
}
