<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Placeholder application dashboard.
 *
 * This exists to prove the Inertia + session-auth integration works. It is not
 * a product dashboard; the feature teams replace the React page (and later this
 * controller's props) with real content.
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        return Inertia::render('Dashboard', [
            'company' => $company === null ? null : [
                'name' => $company->name,
                'status' => $company->status->value,
                'status_label' => $company->status->label(),
                'is_verified' => $company->isVerified(),
            ],
        ]);
    }
}
