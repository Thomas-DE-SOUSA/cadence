<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Event;

use Cadence\Shared\Domain\DomainEvent;
use DateTimeImmutable;

final class ProgramObjectivesRevised extends DomainEvent
{
    public const NAME = 'program.objectives-revised';

    public function __construct(
        string $aggregateId,
        DateTimeImmutable $occurredAt,
        public readonly string $tenantId,
        public readonly int $count,
    ) {
        parent::__construct($aggregateId, $occurredAt);
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function payload(): array
    {
        return ['tenant_id' => $this->tenantId, 'count' => $this->count];
    }
}
