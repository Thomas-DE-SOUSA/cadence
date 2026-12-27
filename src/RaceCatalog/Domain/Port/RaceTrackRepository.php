<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Model\RaceTrack;

interface RaceTrackRepository
{
    /** Saves the track, replacing the one already attached to the same event. */
    public function save(RaceTrack $track): void;

    public function remove(string $trackId): void;

    /** @return list<RaceTrack> the tracks of one edition */
    public function ofEdition(string $raceId, string $editionDate): array;

    /**
     * What the search needs, without the points.
     *
     * @param list<string> $raceIds
     *
     * @return list<array{race_id: string, edition_date: string, event_distance_meters: int, elevation_gain_meters: ?int}>
     */
    public function summaries(array $raceIds): array;

    /** An edition's date was corrected: its tracks follow. */
    public function moveEdition(string $raceId, string $fromDate, string $toDate): void;

    /** Number of races with at least one track. */
    public function racesWithTrack(): int;
}
