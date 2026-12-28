<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Port;

use Cadence\Shared\Domain\TenantId;

/** Read-only bridge to the logged runs, for the race estimate and the after-race review. */
interface RunHistoryProvider
{
    /** @return list<array{date: string, meters: int, seconds: int}> every run, newest first */
    public function runsFor(TenantId $tenant): array;

    /**
     * The run of race day — the longest that day, if it covers most of the race — kilometre by kilometre.
     *
     * @return list<array{meters: int, seconds: int}>|null
     */
    public function raceDaySplits(TenantId $tenant, string $date, int $raceMeters): ?array;
}
