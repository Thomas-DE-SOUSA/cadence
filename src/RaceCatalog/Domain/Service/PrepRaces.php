<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use DateTimeImmutable;

/**
 * Tune-up races for a goal race: a shorter race of the same terrain, some weeks
 * before — a 5-10 km before a 10 km, a half before a marathon. Pure.
 *
 * @phpstan-type Window array{from: string, to: string, minMeters: int, maxMeters: int, idealMeters: int, trail: bool}
 * @phpstan-type PrepRace array{raceId: string, date: string, name: string, city: string, distanceKm: int, eventName: string, distanceMeters: int, elevationGainMeters: ?int, weeksBefore: int}
 */
final class PrepRaces
{
    public const RADIUS_METERS = 80_000;

    private const MAX = 6;

    /** @return Window */
    public static function window(string $goalDate, int $goalMeters, bool $trail): array
    {
        $km = $goalMeters / 1000;
        // [shortest share, longest share, weeks before: earliest, latest]
        [$min, $max, $earliest, $latest] = match (true) {
            $km <= 12 => [0.0, 1.0, 8, 2],
            $km <= 25 => [0.35, 0.75, 8, 3],
            $km <= 45 => [0.4, 0.7, 10, 4],
            default => [0.3, 0.6, 12, 4],
        };
        $date = new DateTimeImmutable($goalDate);
        $minMeters = max(5000, (int) round($goalMeters * $min));
        $maxMeters = max($minMeters, (int) round($goalMeters * $max));

        return [
            'from' => $date->modify("-{$earliest} weeks")->format('Y-m-d'),
            'to' => $date->modify("-{$latest} weeks")->format('Y-m-d'),
            'minMeters' => $minMeters,
            'maxMeters' => $maxMeters,
            'idealMeters' => (int) round(($minMeters + $maxMeters) / 2),
            'trail' => $trail,
        ];
    }

    /**
     * @param list<Race> $races
     *
     * @return list<PrepRace> by date, one event per race (the closest to the ideal distance)
     */
    public static function pick(array $races, string $goalDate, int $goalMeters, bool $trail, GeoPoint $origin, string $today): array
    {
        $w = self::window($goalDate, $goalMeters, $trail);
        $from = max($w['from'], $today);
        $goal = new DateTimeImmutable($goalDate);
        $found = [];
        foreach ($races as $race) {
            $distance = $race->location()->metersTo($origin);
            if ($distance > self::RADIUS_METERS) {
                continue;
            }
            foreach ($race->editions() as $edition) {
                if ($edition->date < $from || $edition->date > $w['to']) {
                    continue;
                }
                $best = null;
                foreach ($edition->events as $event) {
                    $isTrail = $event->kind === RaceKind::TRAIL || $event->kind === RaceKind::ULTRA;
                    if ($isTrail !== $trail || $event->distanceMeters < $w['minMeters'] || $event->distanceMeters > $w['maxMeters']) {
                        continue;
                    }
                    if ($best === null || abs($event->distanceMeters - $w['idealMeters']) < abs($best->distanceMeters - $w['idealMeters'])) {
                        $best = $event;
                    }
                }
                if ($best !== null) {
                    $found[] = [
                        'raceId' => $race->id()->value,
                        'date' => $edition->date,
                        'name' => $race->name(),
                        'city' => $race->city(),
                        'distanceKm' => (int) round($distance / 1000),
                        'eventName' => $best->name,
                        'distanceMeters' => $best->distanceMeters,
                        'elevationGainMeters' => $best->elevationGainMeters,
                        'weeksBefore' => intdiv((int) $goal->diff(new DateTimeImmutable($edition->date))->days, 7),
                    ];
                }
            }
        }
        usort($found, static fn (array $a, array $b): int => [$a['date'], $a['distanceKm']] <=> [$b['date'], $b['distanceKm']]);

        return array_slice($found, 0, self::MAX);
    }
}
