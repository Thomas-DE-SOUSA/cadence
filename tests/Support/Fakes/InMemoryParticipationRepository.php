<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\Shared\Domain\TenantId;

final class InMemoryParticipationRepository implements ParticipationRepository
{
    /** @var array<string, Participation> keyed by tenant|race|date */
    public array $store = [];

    public function save(Participation $participation): void
    {
        $this->store[$participation->tenant->value.'|'.$participation->raceId.'|'.$participation->editionDate] = $participation;
    }

    public function moveEdition(string $raceId, string $fromDate, string $toDate): void
    {
        foreach ($this->store as $key => $p) {
            if ($p->raceId === $raceId && $p->editionDate === $fromDate) {
                unset($this->store[$key]);
                $this->save(Participation::fromSnapshot([...$p->toSnapshot(), 'edition_date' => $toDate]));
            }
        }
    }

    public function remove(TenantId $tenant, string $raceId, string $editionDate): void
    {
        unset($this->store[$tenant->value.'|'.$raceId.'|'.$editionDate]);
    }

    public function ofRace(TenantId $tenant, string $raceId): array
    {
        return array_values(array_filter($this->store, static fn (Participation $p): bool => $p->tenant->equals($tenant) && $p->raceId === $raceId));
    }

    public function editionsRun(TenantId $tenant, array $raceIds): array
    {
        return array_values(array_map(
            static fn (Participation $p): array => ['race_id' => $p->raceId, 'edition_date' => $p->editionDate],
            array_filter($this->store, static fn (Participation $p): bool => $p->tenant->equals($tenant) && in_array($p->raceId, $raceIds, true)),
        ));
    }
}
