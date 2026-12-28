<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Provider;

use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Port\RaceCourseProvider;
use Cadence\Training\Domain\ValueObject\RaceCourse;
use Illuminate\Support\Facades\DB;

/**
 * Read-only bridge to the race catalogue (the mirror of RaceCatalog's TrainingRaceTargets):
 * a program names the race and its date, and the chosen event's distance (set by
 * "Mon objectif" or "Choisir la course"); older programs fall back on a RACE_TIME
 * objective's distance, then on their "Race — Event" goal.
 */
final class CatalogRaceCourseProvider implements RaceCourseProvider
{
    /** Same tolerance as the catalogue between an event and its GPX. */
    private const SAME_EVENT = 0.03;

    public function forProgram(string $programId, TenantId $tenant): ?RaceCourse
    {
        $program = DB::table('training_programs')->where('tenant_id', $tenant->value)->where('id', $programId)->whereNull('deleted_at')
            ->first(['goal', 'target_race_name', 'target_race_date', 'target_race_event_meters', 'objectives']);
        if ($program === null || (string) $program->target_race_name === '' || $program->target_race_date === null) {
            return null;
        }
        $name = trim((string) $program->target_race_name);
        $date = substr((string) $program->target_race_date, 0, 10);

        foreach (DB::table('races')->whereNull('deleted_at')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->get(['id', 'name', 'editions']) as $race) {
            /** @var list<array{date: string, events: list<array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string}>}> $editions */
            $editions = json_decode((string) $race->editions, true) ?: [];
            foreach ($editions as $edition) {
                if ($edition['date'] !== $date || $edition['events'] === []) {
                    continue;
                }
                $event = $this->eventOf($edition['events'], (string) $program->goal, $program->target_race_event_meters !== null ? (int) $program->target_race_event_meters : $this->raceDistance((string) $program->objectives));
                if ($event === null) {
                    return null;
                }
                $track = $this->trackOf((string) $race->id, $date, $event['distance_meters']);

                return new RaceCourse(
                    (string) $race->name,
                    $event['name'],
                    $track['distance'] ?? $event['distance_meters'], // the GPX's own length once there is one
                    $track['gain'] ?? $event['elevation_gain_meters'],
                    $event['kind'] !== 'ROAD',
                    $track['profile'] ?? [],
                    (string) $race->id,
                    $date,
                );
            }
        }

        return null;
    }

    /**
     * @param list<array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string}> $events
     *
     * @return array{name: string, distance_meters: int, elevation_gain_meters: ?int, kind: string}|null
     */
    private function eventOf(array $events, string $goal, ?int $distance): ?array
    {
        if ($distance !== null) {
            foreach ($events as $e) {
                if (abs($e['distance_meters'] - $distance) <= $distance * self::SAME_EVENT) {
                    return $e;
                }
            }
        }
        $chosen = trim((string) (explode(' — ', $goal, 2)[1] ?? ''));
        foreach ($events as $e) {
            if ($chosen !== '' && mb_strtolower($e['name']) === mb_strtolower($chosen)) {
                return $e;
            }
        }

        return count($events) === 1 ? $events[0] : null;
    }

    private function raceDistance(string $objectives): ?int
    {
        foreach ((array) json_decode($objectives, true) as $o) {
            if (is_array($o) && ($o['type'] ?? '') === 'RACE_TIME' && (int) ($o['target_distance_meters'] ?? 0) > 0) {
                return (int) $o['target_distance_meters'];
            }
        }

        return null;
    }

    /** @return array{distance: int, gain: ?int, profile: list<array{d: int, e: int, lat?: float, lon?: float}>}|null */
    private function trackOf(string $raceId, string $date, int $distance): ?array
    {
        foreach (DB::table('race_tracks')->where('race_id', $raceId)->where('edition_date', $date)->get(['event_distance_meters', 'distance_meters', 'elevation_gain_meters', 'points']) as $t) {
            if (abs((int) $t->event_distance_meters - $distance) <= $distance * self::SAME_EVENT) {
                /** @var list<array{d: int, e: int, lat?: float, lon?: float}> $points */
                $points = json_decode((string) $t->points, true) ?: [];

                return [
                    'distance' => (int) $t->distance_meters,
                    'gain' => $t->elevation_gain_meters !== null ? (int) $t->elevation_gain_meters : null,
                    'profile' => array_map(static fn (array $p): array => isset($p['lat'], $p['lon'])
                        ? ['d' => (int) $p['d'], 'e' => (int) $p['e'], 'lat' => (float) $p['lat'], 'lon' => (float) $p['lon']]
                        : ['d' => (int) $p['d'], 'e' => (int) $p['e']], $points),
                ];
            }
        }

        return null;
    }
}
