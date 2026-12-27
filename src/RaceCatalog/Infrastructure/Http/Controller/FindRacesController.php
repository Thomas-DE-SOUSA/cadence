<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Domain\Service\RaceName;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /races/find?q= — upcoming races whose name (or town) holds every word typed,
 * with their events: "Choisir la course" on a training program picks one here.
 */
final class FindRacesController
{
    private const LIMIT = 10;

    public function __construct(private readonly Clock $clock)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $query = RaceName::normalize((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['races' => []]);
        }
        $today = $this->clock->now()->format('Y-m-d');
        $longest = collect(explode(' ', $query))->sortByDesc(static fn (string $w): int => strlen($w))->first();

        $found = [];
        foreach (DB::table('races')->whereNull('deleted_at')->where('last_edition_date', '>=', $today)
            ->where(fn ($q) => $q->where('normalized_name', 'like', "%{$longest}%")->orWhereRaw('lower(city) like ?', ['%'.$longest.'%']))
            ->orderBy('last_edition_date')->limit(200)->get(['id', 'name', 'city', 'editions']) as $race) {
            if (! RaceName::matches((string) $race->name.' '.(string) $race->city, $query)) {
                continue;
            }
            /** @var list<array{date: string, events: list<array{name: string, distance_meters: int, elevation_gain_meters: ?int}>}> $editions */
            $editions = json_decode((string) $race->editions, true) ?: [];
            foreach ($editions as $e) {
                if ($e['date'] < $today || $e['events'] === []) {
                    continue;
                }
                $found[] = [
                    'raceId' => (string) $race->id,
                    'name' => (string) $race->name,
                    'city' => (string) $race->city,
                    'date' => $e['date'],
                    'events' => array_map(static fn (array $v): array => ['name' => $v['name'], 'distanceMeters' => $v['distance_meters'], 'elevationGainMeters' => $v['elevation_gain_meters']], $e['events']),
                ];
            }
        }
        usort($found, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
        $found = array_slice($found, 0, self::LIMIT);

        // A GPX added to an event measures its D+ better than the source's figure.
        $tracks = DB::table('race_tracks')->whereIn('race_id', array_column($found, 'raceId'))->whereNotNull('elevation_gain_meters')
            ->get(['race_id', 'edition_date', 'event_distance_meters', 'elevation_gain_meters']);
        foreach ($found as &$race) {
            foreach ($race['events'] as &$event) {
                foreach ($tracks as $t) {
                    if ($t->race_id === $race['raceId'] && $t->edition_date === $race['date']
                        && abs((int) $t->event_distance_meters - $event['distanceMeters']) <= $event['distanceMeters'] * RaceTrack::SAME_EVENT_TOLERANCE) {
                        $event['elevationGainMeters'] = (int) $t->elevation_gain_meters;
                    }
                }
            }
            unset($event);
        }
        unset($race);

        return response()->json(['races' => $found]);
    }
}
