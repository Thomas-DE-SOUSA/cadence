<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Model;

use Cadence\RaceCatalog\Domain\Service\RouteProfile;
use DateTimeImmutable;

/**
 * The course of one event of an edition, as a GPX added by hand. Kept apart from
 * the race (the sync never touches it); its D+ wins over the sources' figure.
 *
 * @phpstan-type TrackPoint array{d: int, e: int, lat: float, lon: float}
 * @phpstan-type RaceTrackSnapshot array{id: string, race_id: string, edition_date: string, event_distance_meters: int, distance_meters: int, elevation_gain_meters: ?int, points: list<TrackPoint>, attached_at: string}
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
    ) {
    }

    /** @param list<array{lat: float, lon: float, ele: ?float}> $route */
    public static function attach(string $id, string $raceId, string $editionDate, int $eventDistanceMeters, array $route, DateTimeImmutable $now): self
    {
        $profile = RouteProfile::of($route);

        return new self($id, $raceId, $editionDate, $eventDistanceMeters, $profile['distanceMeters'], $profile['elevationGainMeters'], $profile['points'], $now);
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
        ];
    }

    /** @param RaceTrackSnapshot $s */
    public static function fromSnapshot(array $s): self
    {
        return new self($s['id'], $s['race_id'], $s['edition_date'], $s['event_distance_meters'], $s['distance_meters'], $s['elevation_gain_meters'], $s['points'], new DateTimeImmutable($s['attached_at']));
    }
}
