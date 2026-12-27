<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\TidyCityNames;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Service\CatalogScope;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\Shared\Application\AuditTrail;
use Cadence\Shared\Application\EventPublisher;
use Cadence\Shared\Clock\Clock;

/**
 * Gives every race's town its official name ("St brieuc" → "Saint-Brieuc").
 * New races get it when a source lists them; this catches up the catalogue.
 */
final readonly class TidyCityNamesUseCase
{
    public function __construct(
        private RaceRepository $races,
        private Geocoder $geocoder,
        private Clock $clock,
        private EventPublisher $eventPublisher,
        private AuditTrail $auditTrail,
    ) {
    }

    /** @return list<array{from: string, to: string}> the renamed towns */
    public function execute(bool $dryRun = false): array
    {
        $renamed = [];
        foreach ($this->races->all() as $race) {
            $before = $race->city();
            $town = $this->geocoder->municipality($before, $race->department());
            if ($town === null || ! $race->tidyCity($town->officialName, $this->clock->now())) {
                continue;
            }
            $renamed[] = ['from' => $before, 'to' => $race->city()];
            $events = $race->releaseEvents();
            if ($dryRun) {
                continue;
            }
            $this->races->save($race, $events);
            $this->eventPublisher->publish($events);
            $this->auditTrail->record($events[0]->name(), CatalogScope::tenant(), $race->id()->value, $race->toSnapshot(), $this->clock->now());
        }

        return $renamed;
    }
}
