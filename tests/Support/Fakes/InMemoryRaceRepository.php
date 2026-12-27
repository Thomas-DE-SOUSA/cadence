<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\BoundingBox;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Domain\DomainEvent;

final class InMemoryRaceRepository implements RaceRepository
{
    /** @var array<string, array<string, mixed>> snapshots, so a test never shares an instance with the use case */
    private array $store = [];

    /** @var list<DomainEvent> */
    public array $outbox = [];

    public function save(Race $race, array $events): void
    {
        $this->store[$race->id()->value] = $race->toSnapshot();
        foreach ($events as $event) {
            $this->outbox[] = $event;
        }
    }

    public function ofId(RaceId $id): ?Race
    {
        return isset($this->store[$id->value]) ? Race::fromSnapshot($this->store[$id->value]) : null;
    }

    public function ofSourceRef(SourceRef $ref): ?Race
    {
        foreach ($this->store as $s) {
            if (in_array($ref->toArray(), $s['source_refs'], true)) {
                return Race::fromSnapshot($s);
            }
        }

        return null;
    }

    public function all(): array
    {
        return array_values(array_map(static fn (array $s): Race => Race::fromSnapshot($s), $this->store));
    }

    public function within(BoundingBox $box, ?string $from, ?string $to): array
    {
        $out = [];
        foreach ($this->store as $s) {
            $race = Race::fromSnapshot($s);
            $dates = array_column($s['editions'], 'date');
            $inWindow = array_filter($dates, static fn (string $d): bool => ($from === null || $d >= $from) && ($to === null || $d <= $to));
            if ($box->contains($race->location()) && $inWindow !== []) {
                $out[] = $race;
            }
        }

        return $out;
    }

    public function stats(string $today): array
    {
        $upcoming = array_filter($this->store, static fn (array $s): bool => max(array_column($s['editions'], 'date')) >= $today);

        return ['races' => count($this->store), 'upcoming' => count($upcoming)];
    }

    public function count(): int
    {
        return count($this->store);
    }
}
