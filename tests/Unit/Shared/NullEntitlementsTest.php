<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\Contracts\EntitlementsContract;
use App\Shared\Entitlements\NullEntitlements;
use Tests\TestCase;

final class NullEntitlementsTest extends TestCase
{
    public function test_container_binds_entitlements_contract_to_null_entitlements_singleton(): void
    {
        $first = app(EntitlementsContract::class);
        $second = app(EntitlementsContract::class);

        $this->assertInstanceOf(NullEntitlements::class, $first);
        $this->assertSame($first, $second);
    }

    public function test_null_entitlements_is_permissive_by_default(): void
    {
        $entitlements = new NullEntitlements;

        $this->assertTrue($entitlements->canUseFeature(1, 'assessments'));
        $this->assertNull($entitlements->limitFor(1, 'active_jobs'));
        $this->assertTrue($entitlements->withinLimit(1, 'active_jobs', 999));
    }
}
