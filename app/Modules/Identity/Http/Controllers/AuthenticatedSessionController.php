<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Repositories\UserRepositoryInterface;
use App\Modules\Identity\Support\ActiveCompanyContext;
use App\Modules\Identity\Support\PortalRedirectResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Session authentication for the Inertia application (web guard only).
 *
 * This deliberately does not touch the /api/v1 contract: external clients keep
 * using Sanctum bearer tokens. Both Candidate and Employer users authenticate
 * here and are redirected to their role-appropriate portal.
 */
final class AuthenticatedSessionController extends Controller
{
    public function __construct(
        private readonly PortalRedirectResolver $redirects,
        private readonly UserRepositoryInterface $users,
        private readonly ActiveCompanyContext $companyContext,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'status' => session('status'),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate($this->redirects, $this->users);

        $request->session()->regenerate();
        $this->companyContext->initializeForSession($request, $user);

        return $this->redirects->intendedRedirect($request, $user);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
