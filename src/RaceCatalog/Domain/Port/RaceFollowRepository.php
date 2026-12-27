<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Model\RaceFollow;
use Cadence\Shared\Domain\TenantId;

interface RaceFollowRepository
{
    public function save(RaceFollow $follow): void;

    public function remove(TenantId $tenant, string $raceId, string $editionDate): void;

    public function of(TenantId $tenant, string $raceId, string $editionDate): ?RaceFollow;

    /** @return list<RaceFollow> every athlete's follows, for the daily watch */
    public function all(): array;

    /** An edition's date was corrected: every follow of it follows (catalogue-wide). */
    public function moveEdition(string $raceId, string $fromDate, string $toDate): void;
}
