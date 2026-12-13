<?php

declare(strict_types=1);

namespace App\Shared\Entitlements;

use App\Shared\Contracts\EntitlementsContract;

/**
 * Permissive default implementation of EntitlementsContract.
 *
 * Allows every feature and imposes no quota caps. Used until the Billing
 * module is implemented and replaces this binding.
 */
final class NullEntitlements implements EntitlementsContract
{
    public function canUseFeature(int $companyId, string $feature): bool
    {
        return true;
    }

    public function limitFor(int $companyId, string $quota): ?int
    {
        return null;
    }

    public function withinLimit(int $companyId, string $quota, int $currentUsage): bool
    {
        return true;
    }
}
