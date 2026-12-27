<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Model\RaceAlert;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;

interface RaceAlertRepository
{
    public function add(RaceAlert $alert): void;

    /** The athlete has seen it: it no longer shows. */
    public function markRead(TenantId $tenant, string $alertId, DateTimeImmutable $at): void;

    public function unreadCount(TenantId $tenant): int;
}
