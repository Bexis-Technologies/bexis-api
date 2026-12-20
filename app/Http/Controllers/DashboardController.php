<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\PortalRedirectResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Role-aware dashboard dispatcher (`/dashboard`).
 *
 * Sends authenticated users to their designated portal (Candidate, Employer,
 * or Filament Admin for SuperAdmin). Unsupported or inactive accounts are
 * signed out and returned to the login screen.
 */
final class DashboardController extends Controller
{
    public function __construct(
        private readonly PortalRedirectResolver $redirects,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $destination = $this->redirects->homeUrl($user);

        if ($destination !== null) {
            return redirect()->to($destination);
        }

        $reason = $this->redirects->rejectionReason($user) ?? 'Your account cannot access this dashboard.';

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', $reason);
    }
}
