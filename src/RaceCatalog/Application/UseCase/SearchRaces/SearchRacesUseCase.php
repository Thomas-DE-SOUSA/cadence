<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\SearchRaces;

use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Exception\InvalidSearch;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Service\RaceSearch;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\Shared\Clock\Clock;

/** Races around a point (read only). Upcoming only, unless past editions are asked for. */
final readonly class SearchRacesUseCase
{
    private const EVERYWHERE_METERS = 1_500_000;

    public const MAX_RADIUS_KM = 300;

    public function __construct(private RaceRepository $races, private Clock $clock)
    {
    }

    /** @return list<RaceResult> */
    public function execute(SearchRacesInput $in): array
    {
        if ($in->radiusKm < 1 || $in->radiusKm > self::MAX_RADIUS_KM) {
            throw InvalidSearch::because(RaceCatalogErrorCode::SEARCH_RADIUS_INVALID, 'Radius must be between 1 and '.self::MAX_RADIUS_KM.' km.');
        }
        if ($in->from !== null && $in->to !== null && $in->from > $in->to) {
            throw InvalidSearch::because(RaceCatalogErrorCode::SEARCH_DATES_INVALID, 'The date window ends before it starts.');
        }

        $today = $this->clock->now()->format('Y-m-d');
        $from = $in->includePast ? $in->from : max($in->from ?? $today, $today);
        $origin = GeoPoint::create($in->latitude, $in->longitude);
        // A name sought is sought everywhere: the race may be far from the place chosen.
        $radius = $in->query !== null && trim($in->query) !== '' ? self::EVERYWHERE_METERS : $in->radiusKm * 1000;

        $hits = RaceSearch::run(
            $this->races->within($origin->boxAround($radius), $from, $in->to),
            $origin,
            $radius,
            $from,
            $in->to,
            $in->minDistanceKm !== null ? $in->minDistanceKm * 1000 : null,
            $in->maxDistanceKm !== null ? $in->maxDistanceKm * 1000 : null,
            $in->maxElevationGain,
            array_values(array_filter(array_map(static fn (string $k): ?RaceKind => RaceKind::tryFrom($k), $in->kinds))),
            $in->openOnly,
            $in->query,
        );

        return array_map(static fn (array $h): RaceResult => new RaceResult(
            $h['race']->id()->value,
            $h['race']->name(),
            $h['race']->city(),
            $h['race']->department(),
            $h['race']->location()->latitude,
            $h['race']->location()->longitude,
            $h['edition']->date,
            $h['edition']->isPastOn($today),
            $h['edition']->registration->value,
            $h['edition']->officialUrl,
            $h['edition']->registrationUrl,
            $h['distanceMeters'],
            array_map(static fn (RaceEvent $e): RaceEventResult => new RaceEventResult($e->name, $e->distanceMeters, $e->elevationGainMeters, $e->kind->value, $e->startTime, $e->priceCents), $h['events']),
        ), $hits);
    }
}
