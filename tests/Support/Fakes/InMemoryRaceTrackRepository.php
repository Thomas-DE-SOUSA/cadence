<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;

final class InMemoryRaceTrackRepository implements RaceTrackRepository
{
    /** @var array<string, RaceTrack> keyed by race|date|event */
    public array $store = [];

    public function save(RaceTrack $track): void
    {
        $this->store[$track->raceId.'|'.$track->editionDate.'|'.$track->eventDistanceMeters] = $track;
    }

    public function ofEdition(string $raceId, string $editionDate): array
    {
        return array_values(array_filter($this->store, static fn (RaceTrack $t): bool => $t->raceId === $raceId && $t->editionDate === $editionDate));
    }

    public function summaries(array $raceIds): array
    {
        return array_values(array_map(static fn (RaceTrack $t): array => [
            'race_id' => $t->raceId, 'edition_date' => $t->editionDate, 'event_distance_meters' => $t->eventDistanceMeters, 'elevation_gain_meters' => $t->elevationGainMeters,
        ], array_filter($this->store, static fn (RaceTrack $t): bool => in_array($t->raceId, $raceIds, true))));
    }

    public function remove(string $trackId): void
    {
        $this->store = array_filter($this->store, static fn (RaceTrack $t): bool => $t->id !== $trackId);
    }

    public function moveEdition(string $raceId, string $fromDate, string $toDate): void
    {
        foreach ($this->store as $key => $t) {
            if ($t->raceId === $raceId && $t->editionDate === $fromDate) {
                $s = $t->toSnapshot();
                unset($this->store[$key]);
                $this->save(RaceTrack::fromSnapshot([...$s, 'edition_date' => $toDate]));
            }
        }
    }

    public function racesWithTrack(): int
    {
        return count(array_unique(array_map(static fn (RaceTrack $t): string => $t->raceId, $this->store)));
    }
}
