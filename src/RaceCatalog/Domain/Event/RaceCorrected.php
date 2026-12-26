<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Event;

use Cadence\Shared\Domain\DomainEvent;
use DateTimeImmutable;

/** A race was corrected by hand; the corrected fields are now locked against the sync. */
final class RaceCorrected extends DomainEvent
{
    public const NAME = 'race.corrected';

    /** @param list<string> $fields */
    public function __construct(string $aggregateId, DateTimeImmutable $occurredAt, public readonly string $year, public readonly array $fields)
    {
        parent::__construct($aggregateId, $occurredAt);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function payload(): array
    {
        return ['year' => $this->year, 'fields' => $this->fields];
    }
}
