<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Event;

use Cadence\Shared\Domain\DomainEvent;
use DateTimeImmutable;

/** A race's town now carries its official name ("St brieuc" → "Saint-Brieuc"). */
final class RaceCityRenamed extends DomainEvent
{
    public const NAME = 'race.city-renamed';

    public function __construct(string $aggregateId, DateTimeImmutable $occurredAt, public readonly string $from, public readonly string $to)
    {
        parent::__construct($aggregateId, $occurredAt);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function payload(): array
    {
        return ['from' => $this->from, 'to' => $this->to];
    }
}
