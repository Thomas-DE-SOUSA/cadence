<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent;

use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;

/** The catalogue is shared by every account: tracks are not tenant-scoped, like races. */
final class EloquentRaceTrackRepository implements RaceTrackRepository
{
    public function save(RaceTrack $track): void
    {
        $s = $track->toSnapshot();
        RaceTrackModel::query()->updateOrCreate(
            ['race_id' => $s['race_id'], 'edition_date' => $s['edition_date'], 'event_distance_meters' => $s['event_distance_meters']],
            ['id' => $s['id'], 'distance_meters' => $s['distance_meters'], 'elevation_gain_meters' => $s['elevation_gain_meters'], 'points' => $s['points'], 'attached_at' => $track->attachedAt, 'source_name' => $track->sourceName, 'source_url' => $track->sourceUrl],
        );
    }

    public function remove(string $trackId): void
    {
        RaceTrackModel::query()->whereKey($trackId)->delete();
    }

    public function ofEdition(string $raceId, string $editionDate): array
    {
        return array_values(RaceTrackModel::query()->where('race_id', $raceId)->where('edition_date', $editionDate)->get()
            ->map(static fn (RaceTrackModel $m): RaceTrack => RaceTrack::fromSnapshot([
                'id' => $m->id,
                'race_id' => $m->race_id,
                'edition_date' => $m->edition_date,
                'event_distance_meters' => $m->event_distance_meters,
                'distance_meters' => $m->distance_meters,
                'elevation_gain_meters' => $m->elevation_gain_meters,
                'points' => $m->points,
                'attached_at' => $m->attached_at->format(DATE_ATOM),
                'source_name' => $m->source_name,
                'source_url' => $m->source_url,
            ]))->all());
    }

    public function summaries(array $raceIds): array
    {
        if ($raceIds === []) {
            return [];
        }

        return array_values(RaceTrackModel::query()->whereIn('race_id', $raceIds)->get(['race_id', 'edition_date', 'event_distance_meters', 'elevation_gain_meters'])
            ->map(static fn (RaceTrackModel $m): array => [
                'race_id' => $m->race_id,
                'edition_date' => $m->edition_date,
                'event_distance_meters' => $m->event_distance_meters,
                'elevation_gain_meters' => $m->elevation_gain_meters,
            ])->all());
    }

    public function moveEdition(string $raceId, string $fromDate, string $toDate): void
    {
        RaceTrackModel::query()->where('race_id', $raceId)->where('edition_date', $fromDate)->update(['edition_date' => $toDate]);
    }

    public function racesWithTrack(): int
    {
        return RaceTrackModel::query()->distinct()->count('race_id');
    }
}
