<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/**
 * Contract for checking what a company is entitled to do under its plan.
 *
 * Lives in Shared so future feature modules (Jobs, Recruitment, Assessments)
 * can depend on a stable seam without coupling directly to a Billing module
 * before billing is built. Takes a primitive `$companyId` rather than a
 * Company model so Shared stays free of module dependencies.
 *
 * Until a real Billing module exists, SharedServiceProvider binds this to
 * NullEntitlements (permissive default). When billing ships, bind the
 * plan-backed implementation in its place without changing callers.
 */
interface EntitlementsContract
{
    /**
     * Whether the company has access to a named feature (e.g. "assessments").
     */
    public function canUseFeature(int $companyId, string $feature): bool;

    /**
     * Numeric cap for a named quota (e.g. "active_jobs"), or null when unlimited.
     */
    public function limitFor(int $companyId, string $quota): ?int;

    /**
     * Whether `$currentUsage` is strictly below the company's cap for `$quota`
     * (i.e. the company may create one more resource).
     */
    public function withinLimit(int $companyId, string $quota, int $currentUsage): bool;
}
