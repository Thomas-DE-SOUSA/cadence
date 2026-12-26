<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/**
 * The search rules: exact radius, date window, and per-event filters. A race
 * edition is kept when at least one of its events fits; only those events are shown.
 * An edition whose events are not known yet only shows up when no event filter is set.
 */
final class RaceSearch
{
    /**
     * @param list<Race>     $races
     * @param list<RaceKind> $kinds
     *
     * @return list<array{race: Race, edition: Edition, events: list<RaceEvent>, distanceMeters: int}> soonest first, then nearest
     */
    public static function run(
        array $races,
        GeoPoint $origin,
        int $radiusMeters,
        ?string $from,
        ?string $to,
        ?int $minDistanceMeters,
        ?int $maxDistanceMeters,
        ?int $maxElevationGain,
        array $kinds,
        bool $openOnly,
        ?string $query,
    ): array {
        $hits = [];
        foreach ($races as $race) {
            $away = $origin->metersTo($race->location());
            if ($away > $radiusMeters || ($query !== null && trim($query) !== '' && ! RaceName::matches($race->name(), $query))) {
                continue;
            }
            foreach ($race->editions() as $edition) {
                if (($from !== null && $edition->date < $from) || ($to !== null && $edition->date > $to)) {
                    continue;
                }
                if ($openOnly && $edition->registration !== RegistrationStatus::OPEN) {
                    continue;
                }
                $events = array_values(array_filter(
                    $edition->events,
                    static fn (RaceEvent $e): bool => ($minDistanceMeters === null || $e->distanceMeters >= $minDistanceMeters)
                        && ($maxDistanceMeters === null || $e->distanceMeters <= $maxDistanceMeters)
                        && ($maxElevationGain === null || ($e->elevationGainMeters ?? 0) <= $maxElevationGain)
                        && ($kinds === [] || in_array($e->kind, $kinds, true)),
                ));
                $filtersOnEvents = $minDistanceMeters !== null || $maxDistanceMeters !== null || $maxElevationGain !== null || $kinds !== [];
                if ($events !== [] || ($edition->events === [] && ! $filtersOnEvents)) {
                    $hits[] = ['race' => $race, 'edition' => $edition, 'events' => $events, 'distanceMeters' => $away];
                }
            }
        }
        usort($hits, static fn (array $a, array $b): int => [$a['edition']->date, $a['distanceMeters']] <=> [$b['edition']->date, $b['distanceMeters']]);

        return $hits;
    }
}
