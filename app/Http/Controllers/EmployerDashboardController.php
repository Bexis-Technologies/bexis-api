<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\ActiveCompanyContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employer / HR portal dashboard shell (`GET /employer/dashboard`).
 *
 * Gated by `portal:employer` middleware (users with an eligible active
 * CompanyMembership, plus SuperAdmin bypass). Resolves only the verified
 * active membership's company summary for the current session.
 */
final class EmployerDashboardController extends Controller
{
    public function __construct(
        private readonly ActiveCompanyContext $context,
    ) {}

    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $membership = $this->context->resolveForRequest(
            $request,
            $user,
            requirePortalEligibleCompany: true,
            allowFallback: true,
        );
        $company = $membership?->company;

        return Inertia::render('Employer/Dashboard', [
            'company' => $company === null ? null : [
                'id' => $company->getKey(),
                'name' => $company->name,
                'status' => $company->status->value,
                'status_label' => $company->status->label(),
                'is_verified' => $company->isVerified(),
            ],
        ]);
    }
}
