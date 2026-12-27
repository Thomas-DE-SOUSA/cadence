<?php

declare(strict_types=1);

namespace Cadence\Training\Application\UseCase\TargetRace;

use Cadence\Shared\Application\AuditTrail;
use Cadence\Shared\Application\EventPublisher;
use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Clock\Clock;
use Cadence\Training\Domain\Event\ProgramRaceTargeted;
use Cadence\Training\Domain\Exception\ProgramNotFound;
use Cadence\Training\Domain\Port\TrainingProgramRepository;
use Cadence\Training\Domain\ValueObject\ProgramId;

/** "Choisir la course": points an existing program at a race and one of its events. */
final readonly class TargetRaceUseCase
{
    public function __construct(
        private TrainingProgramRepository $programs,
        private Clock $clock,
        private EventPublisher $eventPublisher,
        private AuditTrail $auditTrail,
    ) {
    }

    public function execute(string $programId, string $raceName, string $raceDate, ?int $eventMeters, ExecutionContext $context): void
    {
        $id = ProgramId::fromString($programId);
        $program = $this->programs->ofId($id, $context->tenant);
        if ($program === null) {
            throw ProgramNotFound::withId($id);
        }

        $program->targetRace($raceName, $raceDate, $eventMeters, $this->clock->now());

        $events = $program->releaseEvents();
        if ($events === []) {
            return;
        }
        $this->programs->save($program, $events);
        $this->eventPublisher->publish($events);
        $this->auditTrail->record(ProgramRaceTargeted::NAME, $context->tenant, $id->value, ['race_name' => $raceName, 'race_date' => $raceDate, 'event_meters' => $eventMeters], $this->clock->now());
    }
}
