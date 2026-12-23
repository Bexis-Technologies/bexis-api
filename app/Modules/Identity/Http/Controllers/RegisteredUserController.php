<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Company\Actions\RegisterCompanyAction;
use App\Modules\Company\Enums\CompanySize;
use App\Modules\Company\Http\Requests\RegisterCompanyRequest;
use App\Modules\Identity\Actions\RegisterCandidateAction;
use App\Modules\Identity\Http\Requests\RegisterCandidateRequest;
use App\Modules\Identity\Support\ActiveCompanyContext;
use App\Modules\Identity\Support\PortalRedirectResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared Inertia registration controller for Candidate and Employer sign-ups.
 *
 * Thin adapter over RegisterCandidateAction and RegisterCompanyAction (reusing
 * the exact same company registration transaction and validation rules as
 * POST /api/v1/register without minting unused API tokens for browser sessions).
 */
final class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly RegisterCandidateAction $registerCandidate,
        private readonly RegisterCompanyAction $registerCompany,
        private readonly PortalRedirectResolver $redirects,
        private readonly ActiveCompanyContext $companyContext,
    ) {}

    public function create(Request $request): Response
    {
        $requestedType = (string) $request->query('type', PortalRedirectResolver::PORTAL_CANDIDATE);
        $accountType = in_array($requestedType, [
            PortalRedirectResolver::PORTAL_CANDIDATE,
            PortalRedirectResolver::PORTAL_EMPLOYER,
        ], true) ? $requestedType : PortalRedirectResolver::PORTAL_CANDIDATE;

        return Inertia::render('Auth/Register', [
            'accountType' => $accountType,
            'companySizes' => array_map(
                static fn (CompanySize $size): array => [
                    'value' => $size->value,
                    'label' => $size->label(),
                ],
                CompanySize::cases(),
            ),
        ]);
    }

    public function storeCandidate(RegisterCandidateRequest $request): RedirectResponse
    {
        $candidate = $this->registerCandidate->execute($request->toDto());

        Auth::guard('web')->login($candidate);
        $request->session()->regenerate();

        return redirect()
            ->to($this->redirects->homeUrl($candidate) ?? route('candidate.dashboard'))
            ->with('success', 'Your candidate account has been created.');
    }

    public function storeEmployer(RegisterCompanyRequest $request): RedirectResponse
    {
        $registered = $this->registerCompany->execute($request->toDto(), issueApiToken: false);

        Auth::guard('web')->login($registered->owner);
        $request->session()->regenerate();
        $this->companyContext->setInSession($request, $registered->company);

        return redirect()
            ->to($this->redirects->homeUrl($registered->owner) ?? route('employer.dashboard'))
            ->with('success', 'Your company account has been created.');
    }
}
