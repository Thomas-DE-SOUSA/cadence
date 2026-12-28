<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\SearchRacesInput;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\SearchRacesUseCase;
use Cadence\RaceCatalog\Domain\Exception\InvalidSearch;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\RecordingAuditTrail;
use Tests\Support\Fakes\RecordingEventPublisher;

/** Ambon (56) — where Thomas often stays. */
const AMBON = [47.5531, -2.5567];

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->clock = FixedClock::at('2026-12-26T18:00:00+00:00');
    $record = new RecordListingUseCase(
        $this->races,
        new FixedIdGenerator(array_map(fn (int $i) => sprintf('01900000-0000-7000-8000-%012d', $i), range(1, 20))),
        $this->clock,
        new RecordingEventPublisher(),
        new RecordingAuditTrail(),
    );
    $list = function (string $name, float $lat, float $lon, string $date, array $events, string $status = 'OPEN') use ($record): void {
        $record->execute(new RecordListingInput('FFA', 'ffa-'.md5($name.$date), $name, 'X', '56', $lat, $lon, $date, 'https://x.example', null, $status, $events));
    };
    // ~6 km from Ambon
    $list('Trail de la Vilaine', 47.5536, -2.4806, '2027-02-21', [new RaceEventInput('14 km', 14000, 280, 'TRAIL', null, null), new RaceEventInput('28 km', 28000, 640, 'TRAIL', null, null)]);
    // ~17 km
    $list('10 km de Vannes', 47.6582, -2.7608, '2027-03-14', [new RaceEventInput('10 km', 10000, 60, 'ROAD', null, null)]);
    // ~33 km, registrations closed
    $list('Trail des Landes de Lanvaux', 47.7397, -2.2072, '2027-01-17', [new RaceEventInput('42 km', 42000, 900, 'TRAIL', null, null)], 'CLOSED');
    // Paris — far away
    $list('Foulées de Vincennes', 48.8475, 2.4390, '2027-02-07', [new RaceEventInput('10 km', 10000, 40, 'ROAD', null, null)]);
    // Announced by a tourism office, distances unknown yet (~25 km)
    $list('Trail de Questembert', 47.6611, -2.4528, '2027-04-11', []);
    // Already run, last year
    $list('Trail de la Vilaine', 47.5536, -2.4806, '2026-02-22', [new RaceEventInput('28 km', 28000, 640, 'TRAIL', null, null)]);

    $this->search = new SearchRacesUseCase($this->races, $this->clock);
});

function around(array $o = []): SearchRacesInput
{
    return new SearchRacesInput(
        latitude: AMBON[0],
        longitude: AMBON[1],
        radiusKm: $o['radiusKm'] ?? 40,
        from: $o['from'] ?? null,
        to: $o['to'] ?? null,
        minDistanceKm: $o['minDistanceKm'] ?? null,
        maxDistanceKm: $o['maxDistanceKm'] ?? null,
        maxElevationGain: $o['maxElevationGain'] ?? null,
        kinds: $o['kinds'] ?? [],
        openOnly: $o['openOnly'] ?? false,
        includePast: $o['includePast'] ?? false,
        query: $o['query'] ?? null,
    );
}

describe('Feature: Searching races around a place', function (): void {
    it('lists the upcoming races within the radius, soonest first, with their distance from the origin', function (): void {
        $rows = $this->search->execute(around());

        expect(array_column($rows, 'name'))->toBe(['Trail des Landes de Lanvaux', 'Trail de la Vilaine', '10 km de Vannes', 'Trail de Questembert'])
            ->and($rows[1]->date)->toBe('2027-02-21')
            ->and($rows[1]->distanceFromOriginMeters)->toBeGreaterThan(5000)->toBeLessThan(7000)
            ->and(array_column($rows[1]->events, 'distanceMeters'))->toBe([14000, 28000]);
    });

    it('narrows to the chosen radius', function (): void {
        expect(array_column($this->search->execute(around(['radiusKm' => 10])), 'name'))->toBe(['Trail de la Vilaine']);
    });

    it('includes past editions only when asked', function (): void {
        $rows = $this->search->execute(around(['includePast' => true]));

        expect(array_column($rows, 'date'))->toBe(['2026-02-22', '2027-01-17', '2027-02-21', '2027-03-14', '2027-04-11'])
            ->and($rows[0]->isPast)->toBeTrue();
    });

    it('filters on a date window', function (): void {
        expect(array_column($this->search->execute(around(['from' => '2027-02-01', 'to' => '2027-02-28'])), 'name'))->toBe(['Trail de la Vilaine']);
    });

    it('keeps a race when at least one of its events fits the distance range, and only shows those events', function (): void {
        $rows = $this->search->execute(around(['minDistanceKm' => 20, 'maxDistanceKm' => 30]));

        expect(array_column($rows, 'name'))->toBe(['Trail de la Vilaine'])
            ->and(array_column($rows[0]->events, 'distanceMeters'))->toBe([28000]);
    });

    it('filters on maximum elevation gain', function (): void {
        expect(array_column($this->search->execute(around(['maxElevationGain' => 300])), 'name'))->toBe(['Trail de la Vilaine', '10 km de Vannes']);
    });

    it('filters on race kind (ultra = trail of 42 km or more)', function (): void {
        expect(array_column($this->search->execute(around(['kinds' => ['ULTRA']])), 'name'))->toBe(['Trail des Landes de Lanvaux'])
            ->and(array_column($this->search->execute(around(['kinds' => ['ROAD']])), 'name'))->toBe(['10 km de Vannes']);
    });

    it('shows a race with unknown distances only when no event filter is set', function (): void {
        expect(array_column($this->search->execute(around(['from' => '2027-04-01'])), 'name'))->toBe(['Trail de Questembert'])
            ->and($this->search->execute(around(['from' => '2027-04-01', 'kinds' => ['TRAIL']])))->toBe([]);
    });

    it('hides races whose registrations are not open when asked', function (): void {
        expect(array_column($this->search->execute(around(['openOnly' => true])), 'name'))->toBe(['Trail de la Vilaine', '10 km de Vannes', 'Trail de Questembert']);
    });

    it('matches a free-text query on the name, ignoring case and accents', function (): void {
        expect(array_column($this->search->execute(around(['query' => 'LANDES lanvaux'])), 'name'))->toBe(['Trail des Landes de Lanvaux'])
            ->and($this->search->execute(around(['query' => 'marathon'])))->toBe([]);
    });

    it('seeks a name everywhere, not only around the place, and reads "St" as "Saint"', function (): void {
        expect(array_column($this->search->execute(around(['query' => 'foulees vincennes'])), 'name'))->toBe(['Foulées de Vincennes']);
    });

    it('rejects a radius outside 1–300 km', function (): void {
        expect(fn () => $this->search->execute(around(['radiusKm' => 0])))
            ->toThrow(fn (InvalidSearch $e) => expect($e->errorCode)->toBe(RaceCatalogErrorCode::SEARCH_RADIUS_INVALID));
        expect(fn () => $this->search->execute(around(['radiusKm' => 301])))->toThrow(InvalidSearch::class);
    });

    it('rejects a date window that ends before it starts', function (): void {
        expect(fn () => $this->search->execute(around(['from' => '2027-03-01', 'to' => '2027-02-01'])))
            ->toThrow(fn (InvalidSearch $e) => expect($e->errorCode)->toBe(RaceCatalogErrorCode::SEARCH_DATES_INVALID));
    });
});
