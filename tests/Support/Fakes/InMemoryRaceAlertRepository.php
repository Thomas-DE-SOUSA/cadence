<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Domain\Model\RaceAlert;
use Cadence\RaceCatalog\Domain\Port\RaceAlertRepository;
use Cadence\Shared\Domain\TenantId;
use DateTimeImmutable;

final class InMemoryRaceAlertRepository implements RaceAlertRepository
{
    /** @var list<RaceAlert> */
    public array $alerts = [];

    /** @var array<string, true> */
    private array $read = [];

    public function add(RaceAlert $alert): void
    {
        $this->alerts[] = $alert;
    }

    public function markRead(TenantId $tenant, string $alertId, DateTimeImmutable $at): void
    {
        foreach ($this->alerts as $a) {
            if ($a->id === $alertId && $a->tenant->value === $tenant->value) {
                $this->read[$alertId] = true;
            }
        }
    }

    public function unreadCount(TenantId $tenant): int
    {
        return count(array_filter($this->alerts, fn (RaceAlert $a): bool => $a->tenant->value === $tenant->value && ! isset($this->read[$a->id])));
    }
}
