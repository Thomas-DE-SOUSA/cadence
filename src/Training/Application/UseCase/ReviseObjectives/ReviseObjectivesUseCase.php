<?php

declare(strict_types=1);

namespace Cadence\Training\Application\UseCase\ReviseObjectives;

use Cadence\Shared\Application\AuditTrail;
use Cadence\Shared\Application\EventPublisher;
use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;
use Cadence\Training\Application\UseCase\CreateProgram\ObjectiveInput;
use Cadence\Training\Domain\Enum\ObjectiveType;
use Cadence\Training\Domain\Event\ProgramObjectivesRevised;
use Cadence\Training\Domain\Exception\ProgramNotFound;
use Cadence\Training\Domain\Model\Objective;
use Cadence\Training\Domain\Port\TrainingProgramRepository;
use Cadence\Training\Domain\ValueObject\ProgramId;

/** "Modifier les objectifs" of a program. */
final readonly class ReviseObjectivesUseCase
{
    public function __construct(
        private TrainingProgramRepository $programs,
        private IdGenerator $ids,
        private Clock $clock,
        private EventPublisher $eventPublisher,
        private AuditTrail $auditTrail,
    ) {
    }

    /** @param list<ObjectiveInput> $objectives */
    public function execute(string $programId, array $objectives, ExecutionContext $context): void
    {
        $id = ProgramId::fromString($programId);
        $program = $this->programs->ofId($id, $context->tenant)
            ?? throw ProgramNotFound::withId($id);

        $program->reviseObjectives(array_map(fn (ObjectiveInput $o): Objective => new Objective(
            $this->ids->generate(),
            ObjectiveType::from($o->type),
            trim($o->label),
            $o->targetDistanceMeters,
            $o->targetSeconds,
            $o->targetPaceSecondsPerKm,
            $o->targetCount,
        ), $objectives), $this->clock->now());

        $events = $program->releaseEvents();
        $this->programs->save($program, $events);
        $this->eventPublisher->publish($events);
        $this->auditTrail->record(ProgramObjectivesRevised::NAME, $context->tenant, $id->value, ['count' => count($objectives)], $this->clock->now());
    }
}
