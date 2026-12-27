<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\ValueObject\BoundingBox;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Domain\DomainEvent;

/** The global race catalogue (shared by every tenant). */
interface RaceRepository
{
    /**
     * Persists the race and its released events atomically (outbox).
     *
     * @param list<DomainEvent> $events
     */
    public function save(Race $race, array $events): void;

    public function ofId(RaceId $id): ?Race;

    /** @return list<Race> the whole catalogue (a few hundred races) */
    public function all(): array;

    public function ofSourceRef(SourceRef $ref): ?Race;

    /**
     * Races located in the box having at least one edition dated in [from, to] (inclusive, Y-m-d; null = open).
     *
     * @return list<Race>
     */
    public function within(BoundingBox $box, ?string $from, ?string $to): array;

    /** @return array{races: int, upcoming: int} catalogue size; upcoming = with an edition on or after $today */
    public function stats(string $today): array;
}
