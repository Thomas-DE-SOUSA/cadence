<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\AddRaceByLink;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\RaceExtractor;
use Cadence\RaceCatalog\Application\Port\RacePageReader;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\LinkRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Service\CityName;
use Cadence\RaceCatalog\Domain\Service\RaceMatcher;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Clock\Clock;

/**
 * "Ajouter une course" by link, step 1: read the page, extract the race, place
 * it and look for it in the catalogue. Nothing is saved: the athlete checks the
 * draft, then adds it as a listing of the LINK source.
 */
final readonly class AnalyseRacePageUseCase
{
    public const SOURCE = 'LINK';

    public function __construct(
        private RacePageReader $pages,
        private RaceExtractor $extractor,
        private Geocoder $geocoder,
        private RaceRepository $races,
        private Clock $clock,
    ) {
    }

    public function execute(string $url): RaceDraft
    {
        $url = trim($url);
        if (preg_match('#^https?://[^\s/]+\.[^\s/]+#i', $url) !== 1) {
            throw LinkRejected::because(RaceCatalogErrorCode::LINK_INVALID, "\"{$url}\" is not a web address.");
        }
        $race = $this->extractor->extract($url, $this->pages->read($url), $this->clock->now()->format('Y-m-d'))
            ?? throw LinkRejected::because(RaceCatalogErrorCode::NO_RACE_ON_PAGE, "No race on {$url}.");
        $events = array_values(array_filter($race->events, static fn (array $e): bool => $e['distanceMeters'] > 0));
        try {
            Edition::create($race->date, RegistrationStatus::UNKNOWN, null, null, []);
        } catch (InvalidListing) {
            throw LinkRejected::because(RaceCatalogErrorCode::NO_RACE_ON_PAGE, "No race date on {$url}.");
        }
        $town = $this->geocoder->municipality($race->city, $race->department)
            ?? throw LinkRejected::because(RaceCatalogErrorCode::CITY_UNKNOWN, "Where is \"{$race->city}\"?");
        $at = $town->location;

        $listing = new RecordListingInput(
            source: self::SOURCE,
            externalId: $url,
            name: $race->name,
            city: CityName::preferred($race->city, $town->officialName),
            department: $race->department,
            latitude: $at->latitude,
            longitude: $at->longitude,
            date: $race->date,
            officialUrl: $race->officialUrl ?? $url,
            registrationUrl: $race->registrationUrl,
            registrationStatus: 'UNKNOWN',
            events: array_map(static fn (array $e): RaceEventInput => new RaceEventInput($e['name'], $e['distanceMeters'], $e['elevationGainMeters'], $e['kind'], null, $e['priceCents']), $events),
        );
        $known = $this->races->ofSourceRef(SourceRef::of(self::SOURCE, $url))
            ?? RaceMatcher::findIn($this->races->within($at->boxAround(RaceMatcher::SAME_PLACE_METERS), null, null), $race->name, $at);
        $editions = $known?->editions() ?? [];
        $sameYear = array_values(array_filter($editions, static fn (Edition $e): bool => $e->year() === substr($race->date, 0, 4)));

        return new RaceDraft($listing, $race->confidence, $known === null ? null : [
            'raceId' => $known->id()->value,
            'name' => $known->name(),
            'date' => ($sameYear[0] ?? $editions[count($editions) - 1])->date,
        ]);
    }
}
