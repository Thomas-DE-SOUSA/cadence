<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\RecordListing;

use Cadence\RaceCatalog\Application\Service\CatalogScope;
use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;
use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Service\RaceMatcher;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Application\AuditTrail;
use Cadence\Shared\Application\EventPublisher;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;

/**
 * Folds one source listing into the catalogue: a race already known by this
 * source, else the same race known by another source nearby, else a new race.
 */
final readonly class RecordListingUseCase
{
    public function __construct(
        private RaceRepository $races,
        private IdGenerator $ids,
        private Clock $clock,
        private EventPublisher $eventPublisher,
        private AuditTrail $auditTrail,
    ) {
    }

    public function execute(RecordListingInput $input): RecordListingOutput
    {
        $now = $this->clock->now();
        $ref = SourceRef::of($input->source, $input->externalId);
        $location = GeoPoint::create($input->latitude, $input->longitude);
        $edition = Edition::create(
            $input->date,
            RegistrationStatus::tryFrom($input->registrationStatus) ?? RegistrationStatus::UNKNOWN,
            $input->officialUrl,
            $input->registrationUrl,
            array_map(static fn (RaceEventInput $e): RaceEvent => RaceEvent::create(
                $e->name,
                $e->distanceMeters,
                $e->elevationGainMeters,
                RaceKind::tryFrom($e->kind) ?? throw InvalidListing::because(RaceCatalogErrorCode::EVENT_KIND_INVALID, "Unknown race kind \"{$e->kind}\"."),
                $e->startTime,
                $e->priceCents,
            ), $input->events),
        );

        $race = $this->races->ofSourceRef($ref)
            ?? RaceMatcher::findIn($this->races->within($location->boxAround(RaceMatcher::SAME_PLACE_METERS), null, null), $input->name, $location);

        if ($race === null) {
            $race = Race::discover(RaceId::generate($this->ids), $ref, $input->name, $input->city, $input->department, $location, $edition, $now);
            $outcome = ListingOutcome::DISCOVERED;
        } else {
            $outcome = $race->recordListing($ref, $edition, $now);
        }

        $events = $race->releaseEvents();
        if ($outcome === ListingOutcome::UNCHANGED) {
            return new RecordListingOutput($race->id()->value, $outcome);
        }

        $this->races->save($race, $events);
        $this->eventPublisher->publish($events);
        $this->auditTrail->record($events[0]->name(), CatalogScope::tenant(), $race->id()->value, $race->toSnapshot(), $now);

        return new RecordListingOutput($race->id()->value, $outcome);
    }
}
