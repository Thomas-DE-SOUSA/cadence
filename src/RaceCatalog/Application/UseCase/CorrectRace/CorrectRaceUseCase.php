<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\CorrectRace;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Service\CatalogScope;
use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Exception\CorrectionRejected;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\RaceCatalog\Domain\Port\RaceFollowRepository;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;
use Cadence\RaceCatalog\Domain\Service\CityName;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Application\AuditTrail;
use Cadence\Shared\Application\EventPublisher;
use Cadence\Shared\Clock\Clock;

/**
 * "Corriger la fiche": fixes a race by hand; corrected fields are locked against
 * the sync. A corrected date carries the edition's tracks and participations along.
 */
final readonly class CorrectRaceUseCase
{
    public function __construct(
        private RaceRepository $races,
        private Geocoder $geocoder,
        private RaceTrackRepository $tracks,
        private ParticipationRepository $participations,
        private Clock $clock,
        private EventPublisher $eventPublisher,
        private AuditTrail $auditTrail,
        private RaceFollowRepository $follows,
    ) {
    }

    public function execute(CorrectRaceInput $input): void
    {
        $now = $this->clock->now();
        $race = $this->races->ofId(RaceId::fromString($input->raceId))
            ?? throw CorrectionRejected::because(RaceCatalogErrorCode::RACE_NOT_FOUND, "No race {$input->raceId}.");
        $before = array_values(array_filter($race->editions(), static fn (Edition $e): bool => $e->year() === $input->year))[0] ?? null;
        $raceFields = $input->race;
        $town = null;
        if (isset($raceFields['city'])) {
            $town = $this->geocoder->municipality($raceFields['city'], $race->department());
            $raceFields['city'] = CityName::preferred($raceFields['city'], $town?->officialName);
        }

        $edition = $input->edition;
        if ($input->events !== null) {
            $edition['events'] = $this->events($input->events, $before === null ? [] : $before->events);
        }
        $race->correct($raceFields, $town?->location, $input->year, $edition, $now);

        $events = $race->releaseEvents();
        if ($events === []) {
            return;
        }
        $this->races->save($race, $events);
        $after = array_values(array_filter($race->editions(), static fn (Edition $e): bool => $e->year() === $input->year))[0] ?? null;
        if ($before !== null && $after !== null && $before->date !== $after->date) {
            $this->tracks->moveEdition($input->raceId, $before->date, $after->date);
            $this->participations->moveEdition($input->raceId, $before->date, $after->date);
            $this->follows->moveEdition($input->raceId, $before->date, $after->date);
        }
        $this->eventPublisher->publish($events);
        $this->auditTrail->record($events[0]->name(), CatalogScope::tenant(), $input->raceId, $race->toSnapshot(), $now);
    }

    /**
     * @param list<CorrectedEventInput> $corrected
     * @param list<RaceEvent>           $known     the edition's events, whose kind, start and price are kept
     *
     * @return list<RaceEvent>
     */
    private function events(array $corrected, array $known): array
    {
        $fallbackKind = $known[0]->kind ?? RaceKind::ROAD;
        try {
            return array_map(static function (CorrectedEventInput $e) use ($known, $fallbackKind): RaceEvent {
                $same = array_values(array_filter($known, static fn (RaceEvent $k): bool => abs($k->distanceMeters - $e->distanceMeters) <= $k->distanceMeters * 0.03))[0] ?? null;

                return RaceEvent::create($e->name, $e->distanceMeters, $e->elevationGainMeters, $same->kind ?? $fallbackKind, $same?->startTime, $same?->priceCents);
            }, $corrected);
        } catch (InvalidListing $e) {
            throw CorrectionRejected::because(RaceCatalogErrorCode::CORRECTION_INVALID, $e->getMessage());
        }
    }
}
