<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\UseCase\AttachTrack;

use Cadence\RaceCatalog\Application\Port\ElevationLookup;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;

/** "Ajouter le tracé": a GPX for one event of an edition; its D+ is computed (ground elevation filled in when missing). */
final class AttachTrackUseCase
{
    /** Elevations are looked up for at most this many points. */
    private const LOOKUP_POINTS = 400;

    public function __construct(
        private readonly RaceRepository $races,
        private readonly RaceTrackRepository $tracks,
        private readonly ElevationLookup $elevation,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {
    }

    public function execute(AttachTrackInput $input): RaceTrack
    {
        $race = $this->races->ofId(RaceId::fromString($input->raceId));
        $edition = $race === null ? null : array_values(array_filter($race->editions(), static fn (Edition $e): bool => $e->date === $input->editionDate))[0] ?? null;
        if ($edition === null) {
            throw TrackRejected::because(RaceCatalogErrorCode::RACE_NOT_FOUND, "No edition {$input->editionDate} for race {$input->raceId}.");
        }
        $event = array_values(array_filter($edition->events, static fn (RaceEvent $e): bool => $e->distanceMeters === $input->eventDistanceMeters))[0] ?? null;
        if ($event === null) {
            throw TrackRejected::because(RaceCatalogErrorCode::EVENT_NOT_FOUND, "No {$input->eventDistanceMeters} m event on {$input->editionDate}.");
        }

        $track = RaceTrack::attach($this->ids->generate(), $input->raceId, $edition->date, $event->distanceMeters, $this->withElevation($input->route), $this->clock->now(), $input->sourceName, $input->sourceUrl);
        $this->tracks->save($track);

        return $track;
    }

    /**
     * @param list<array{lat: float, lon: float, ele: ?float}> $route
     *
     * @return list<array{lat: float, lon: float, ele: ?float}>
     */
    private function withElevation(array $route): array
    {
        if (! in_array(null, array_column($route, 'ele'), true) || count($route) < 2) {
            return $route;
        }
        $step = max(1, (int) ceil(count($route) / self::LOOKUP_POINTS));
        $sampled = array_values(array_filter($route, static fn (array $p, int $i): bool => $i % $step === 0 || $i === count($route) - 1, ARRAY_FILTER_USE_BOTH));
        $elevations = $this->elevation->elevations(array_map(static fn (array $p): array => ['lat' => $p['lat'], 'lon' => $p['lon']], $sampled));
        if ($elevations === null || count($elevations) !== count($sampled)) {
            return $sampled; // elevations stay unknown: no D+
        }

        return array_map(static fn (array $p, float $e): array => ['lat' => $p['lat'], 'lon' => $p['lon'], 'ele' => $e], $sampled, $elevations);
    }
}
