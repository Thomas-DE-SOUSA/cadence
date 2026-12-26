<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Event;

use Cadence\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final class EditionPublished extends DomainEvent
{
    public const NAME = 'race.edition-published';

    public function __construct(
        string $aggregateId,
        DateTimeImmutable $occurredAt,
        public readonly string $name,
        public readonly string $date,
        public readonly string $source,
    ) {
        parent::__construct($aggregateId, $occurredAt);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function payload(): array
    {
        return ['name' => $this->name, 'date' => $this->date, 'source' => $this->source];
    }
}
