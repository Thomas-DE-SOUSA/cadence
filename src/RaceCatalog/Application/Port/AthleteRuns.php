<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

use Cadence\Shared\Domain\TenantId;

/** Read-only view of the athlete's runs (the Activity context). */
interface AthleteRuns
{
    public function ofId(TenantId $tenant, string $activityId): ?AthleteRun;

    /** @return list<AthleteRun> the runs within $days days of $date, closest first */
    public function around(TenantId $tenant, string $date, int $days): array;
}
