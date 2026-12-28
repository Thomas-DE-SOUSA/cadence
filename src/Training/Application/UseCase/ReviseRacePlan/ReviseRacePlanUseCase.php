<?php

declare(strict_types=1);

namespace Cadence\Training\Application\UseCase\ReviseRacePlan;

use Cadence\Shared\Application\AuditTrail;
use Cadence\Shared\Application\EventPublisher;
use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Clock\Clock;
use Cadence\Training\Domain\Event\ProgramRacePlanRevised;
use Cadence\Training\Domain\Exception\ProgramNotFound;
use Cadence\Training\Domain\Port\TrainingProgramRepository;
use Cadence\Training\Domain\ValueObject\ProgramId;
use Cadence\Training\Domain\ValueObject\RacePlanSettings;

/**
 * "Enregistrer le plan": saves how the race is to be run and its target time.
 *
 * @phpstan-import-type Marker from RacePlanSettings
 */
final readonly class ReviseRacePlanUseCase
{
    public function __construct(
        private TrainingProgramRepository $programs,
        private Clock $clock,
        private EventPublisher $eventPublisher,
        private AuditTrail $auditTrail,
    ) {
    }

    /**
     * @param array<int, int> $locks
     * @param list<Marker> $markers
     */
    public function execute(string $programId, int $targetSeconds, array $locks, array $markers, ?string $startTime, int $mud, int $wind, int $gelEveryMinutes, ExecutionContext $context): void
    {
        $id = ProgramId::fromString($programId);
        $program = $this->programs->ofId($id, $context->tenant)
            ?? throw ProgramNotFound::withId($id);

        $program->reviseRacePlan(RacePlanSettings::of($locks, $markers, $startTime, $mud, $wind, $gelEveryMinutes), $targetSeconds, $this->clock->now());

        $events = $program->releaseEvents();
        $this->programs->save($program, $events);
        $this->eventPublisher->publish($events);
        $this->auditTrail->record(ProgramRacePlanRevised::NAME, $context->tenant, $id->value, ['target_seconds' => $targetSeconds], $this->clock->now());
    }
}
