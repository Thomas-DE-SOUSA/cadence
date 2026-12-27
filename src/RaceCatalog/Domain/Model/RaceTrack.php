<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Service\RouteProfile;
use DateTimeImmutable;

/**
 * The course of one event of an edition, as a GPX added by hand or fetched
 * from a link (then credited to its source). Kept apart from
 * the race (the sync never touches it); its D+ wins over the sources' figure.
 *
 * @phpstan-type TrackPoint array{d: int, e: int, lat: float, lon: float}
 * @phpstan-type RaceTrackSnapshot array{id: string, race_id: string, edition_date: string, event_distance_meters: int, distance_meters: int, elevation_gain_meters: ?int, points: list<TrackPoint>, attached_at: string, source_name?: ?string, source_url?: ?string}
 */
final class RaceTrack
{
    /** @param list<TrackPoint> $points */
    private function __construct(
        public readonly string $id,
        public readonly string $raceId,
        public readonly string $editionDate,
        public readonly int $eventDistanceMeters,
        public readonly int $distanceMeters,
        public readonly ?int $elevationGainMeters,
        public readonly array $points,
        public readonly DateTimeImmutable $attachedAt,
        /** Where the GPX comes from, to credit it ("TraceDeTrail"); null for a file added by hand. */
        public readonly ?string $sourceName = null,
        public readonly ?string $sourceUrl = null,
    ) {
    }

    /** @param list<array{lat: float, lon: float, ele: ?float}> $route */
    public static function attach(string $id, string $raceId, string $editionDate, int $eventDistanceMeters, array $route, DateTimeImmutable $now, ?string $sourceName = null, ?string $sourceUrl = null): self
    {
        $profile = RouteProfile::of($route);

        return new self($id, $raceId, $editionDate, $eventDistanceMeters, $profile['distanceMeters'], $profile['elevationGainMeters'], $profile['points'], $now, $sourceName, $sourceUrl);
    }

    /** Two distances within this ratio are the same event: a source may round it after the track was attached. */
    public const SAME_EVENT_TOLERANCE = 0.03;

    public function isFor(int $eventDistanceMeters): bool
    {
        return abs($this->eventDistanceMeters - $eventDistanceMeters) <= $eventDistanceMeters * self::SAME_EVENT_TOLERANCE;
    }

    /** @return RaceTrackSnapshot */
    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'race_id' => $this->raceId,
            'edition_date' => $this->editionDate,
            'event_distance_meters' => $this->eventDistanceMeters,
            'distance_meters' => $this->distanceMeters,
            'elevation_gain_meters' => $this->elevationGainMeters,
            'points' => $this->points,
            'attached_at' => $this->attachedAt->format(DATE_ATOM),
            'source_name' => $this->sourceName,
            'source_url' => $this->sourceUrl,
        ];
    }

    /** @param RaceTrackSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self($s['id'], $s['race_id'], $s['edition_date'], $s['event_distance_meters'], $s['distance_meters'], $s['elevation_gain_meters'], $s['points'], new DateTimeImmutable($s['attached_at']), $s['source_name'] ?? null, $s['source_url'] ?? null);
    }
}
