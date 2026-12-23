<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Candidate portal dashboard shell (`GET /candidate/dashboard`).
 *
 * Gated by `portal:candidate` middleware (users with an active independent
 * CandidateProfile, plus SuperAdmin bypass).
 */
final class CandidateDashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Candidate/Dashboard');
    }
}
