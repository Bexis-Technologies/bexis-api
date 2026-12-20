<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employer / HR portal dashboard shell (`GET /employer/dashboard`).
 *
 * Gated by `portal:employer` middleware (company members with a Pending or
 * Active company, plus SuperAdmin bypass). Passes only the authenticated
 * user's own company summary.
 */
final class EmployerDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        return Inertia::render('Employer/Dashboard', [
            'company' => $company === null ? null : [
                'name' => $company->name,
                'status' => $company->status->value,
                'status_label' => $company->status->label(),
                'is_verified' => $company->isVerified(),
            ],
        ]);
    }
}
