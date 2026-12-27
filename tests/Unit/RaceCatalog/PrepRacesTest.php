<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Service\PrepRaces;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

function prepRace(string $id, string $name, float $lat, float $lon, string $date, array $events): Race
{
    return Race::fromSnapshot([
        'id' => $id, 'name' => $name, 'city' => 'Ville', 'department' => '56', 'latitude' => $lat, 'longitude' => $lon,
        'editions' => [Edition::create($date, RegistrationStatus::OPEN, null, null, array_map(
            static fn (array $e): RaceEvent => RaceEvent::create("{$e[0]} km", $e[0] * 1000, null, $e[1], null, null),
            $events,
        ))->toSnapshot()],
        'normalized_name' => '', 'source_refs' => [], 'corrections' => null, 'version' => 1,
    ]);
}

describe('Rule: a tune-up race is shorter, of the same terrain, some weeks before the goal', function (): void {
    it('sizes the window to the goal distance', function (): void {
        expect(PrepRaces::window('2027-10-04', 10000, false))->toBe(['from' => '2027-08-09', 'to' => '2027-09-20', 'minMeters' => 5000, 'maxMeters' => 10000, 'idealMeters' => 7500, 'trail' => false])
            ->and(PrepRaces::window('2027-10-04', 42195, false))->toMatchArray(['from' => '2027-07-26', 'to' => '2027-09-06', 'minMeters' => 16878, 'maxMeters' => 29536])
            ->and(PrepRaces::window('2027-10-04', 80000, true))->toMatchArray(['minMeters' => 24000, 'maxMeters' => 48000, 'trail' => true]);
    });

    it('picks road races before a road 10 km, nearby, in the window, by date', function (): void {
        $ambon = GeoPoint::create(47.5531, -2.5567);
        $races = [
            prepRace('r-late', 'Trop tard', 47.56, -2.55, '2027-09-28', [[10, RaceKind::ROAD]]),
            prepRace('r-10', 'Les 10 km de Vannes', 47.66, -2.76, '2027-09-12', [[5, RaceKind::ROAD], [10, RaceKind::ROAD], [21, RaceKind::ROAD]]),
            prepRace('r-trail', 'Trail de Rhuys', 47.52, -2.80, '2027-09-05', [[12, RaceKind::TRAIL]]),
            prepRace('r-far', 'Loin', 48.11, -1.68, '2027-09-05', [[10, RaceKind::ROAD]]),
            prepRace('r-6', 'Foulées d\'Ambon', 47.55, -2.55, '2027-08-22', [[6, RaceKind::ROAD]]),
        ];

        $picked = PrepRaces::pick($races, '2027-10-04', 10000, false, $ambon, '2027-06-01');

        expect(array_column($picked, 'name'))->toBe(['Foulées d\'Ambon', 'Les 10 km de Vannes'])
            ->and($picked[1])->toMatchArray(['eventName' => '5 km', 'weeksBefore' => 3, 'distanceKm' => 19]);
    });

    it('picks a shorter trail before a trail, and nothing already past', function (): void {
        $here = GeoPoint::create(47.5531, -2.5567);
        $races = [
            prepRace('t-1', 'Trail des Landes', 47.6, -2.6, '2027-02-14', [[12, RaceKind::TRAIL], [25, RaceKind::TRAIL]]),
            prepRace('t-2', 'Trail passé', 47.6, -2.6, '2027-01-10', [[25, RaceKind::TRAIL]]),
        ];

        expect(array_column(PrepRaces::pick($races, '2027-03-21', 42000, true, $here, '2027-01-20'), 'eventName'))->toBe(['25 km']);
    });
});
