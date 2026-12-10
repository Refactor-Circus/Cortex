<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures;

use RefactorCircus\Keen\Audit\Contracts\AuditTrail;
use RefactorCircus\Keen\Audit\Data\AuditFilter;
use RefactorCircus\Keen\Audit\Data\AuditPage;
use RuntimeException;

/**
 * An audit trail that is down: Keen asks it whether it is available before
 * every entry it records, and it throws, so every audit write fails.
 */
final class ThrowingAuditTrail implements AuditTrail
{
    public function available(): bool
    {
        throw new RuntimeException('The audit trail is down.');
    }

    public function entries(AuditFilter $filter): AuditPage
    {
        throw new RuntimeException('The audit trail is down.');
    }
}
