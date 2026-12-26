<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\AthleteRun;
use Cadence\RaceCatalog\Application\Port\AthleteRuns;
use Cadence\Shared\Domain\TenantId;

/** Runs per tenant, given up front. */
final class StubAthleteRuns implements AthleteRuns
{
    /** @param array<string, list<AthleteRun>> $byTenant */
    public function __construct(private readonly array $byTenant)
    {
    }

    public function ofId(TenantId $tenant, string $activityId): ?AthleteRun
    {
        foreach ($this->byTenant[$tenant->value] ?? [] as $run) {
            if ($run->id === $activityId) {
                return $run;
            }
        }

        return null;
    }

    public function around(TenantId $tenant, string $date, int $days): array
    {
        return array_values(array_filter(
            $this->byTenant[$tenant->value] ?? [],
            static fn (AthleteRun $r): bool => abs(strtotime($r->date) - strtotime($date)) <= $days * 86_400,
        ));
    }
}
