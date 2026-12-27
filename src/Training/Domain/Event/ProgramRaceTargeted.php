<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Event;

use Cadence\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final class ProgramRaceTargeted extends DomainEvent
{
    public const NAME = 'program.race-targeted';

    public function __construct(
        string $aggregateId,
        DateTimeImmutable $occurredAt,
        public readonly string $tenantId,
        public readonly string $raceName,
        public readonly string $raceDate,
        public readonly ?int $eventMeters,
    ) {
        parent::__construct($aggregateId, $occurredAt);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function payload(): array
    {
        return ['tenant_id' => $this->tenantId, 'race_name' => $this->raceName, 'race_date' => $this->raceDate, 'event_meters' => $this->eventMeters];
    }
}
