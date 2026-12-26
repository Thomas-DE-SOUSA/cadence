<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RecordParticipation;

use Cadence\RaceCatalog\Application\Port\AthleteRuns;
use Cadence\RaceCatalog\Domain\Exception\ParticipationRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;

/** "J'y ai participé": one of my runs is my race on this past edition. */
final class RecordParticipationUseCase
{
    public function __construct(
        private readonly RaceRepository $races,
        private readonly ParticipationRepository $participations,
        private readonly AthleteRuns $runs,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {
    }

    public function execute(RecordParticipationInput $input): Participation
    {
        $race = $this->races->ofId(RaceId::fromString($input->raceId));
        $edition = $race === null ? null : array_values(array_filter($race->editions(), static fn (Edition $e): bool => $e->date === $input->editionDate))[0] ?? null;
        if ($edition === null) {
            throw ParticipationRejected::because(RaceCatalogErrorCode::RACE_NOT_FOUND, "No edition {$input->editionDate} for race {$input->raceId}.");
        }
        $event = array_values(array_filter($edition->events, static fn (RaceEvent $e): bool => $e->distanceMeters === $input->eventDistanceMeters))[0] ?? null;
        if ($event === null && $edition->events !== []) {
            throw ParticipationRejected::because(RaceCatalogErrorCode::EVENT_NOT_FOUND, "No {$input->eventDistanceMeters} m event on {$input->editionDate}.");
        }
        $run = $this->runs->ofId($input->tenant, $input->activityId);
        if ($run === null) {
            throw ParticipationRejected::because(RaceCatalogErrorCode::ACTIVITY_NOT_FOUND, "No run {$input->activityId}.");
        }

        $participation = Participation::record($this->ids->generate(), $input->tenant, $input->raceId, $edition, $event, $run->id, $run->date, $this->clock->now());
        $this->participations->save($participation);

        return $participation;
    }
}
