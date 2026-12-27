<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackInput;
use Cadence\RaceCatalog\Application\UseCase\AttachTrack\AttachTrackUseCase;
use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\Service\RouteProfile;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\InMemoryRaceTrackRepository;
use Tests\Support\Fakes\StubElevationLookup;

const TRACKED_RACE = '01900000-0000-7000-8000-0000000000a1';

/** A straight line north from Muzillac, one point every ~111 m. @return list<array{lat: float, lon: float, ele: ?float}> */
function northLine(int $count, ?callable $ele = null): array
{
    return array_map(static fn (int $i): array => ['lat' => 47.55 + $i * 0.001, 'lon' => -2.48, 'ele' => $ele ? $ele($i) : null], range(0, $count - 1));
}

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->tracks = new InMemoryRaceTrackRepository();
    $race = Race::discover(
        RaceId::fromString(TRACKED_RACE), SourceRef::of('KLIKEGO', 'k-1'), 'Trail de la Vilaine', 'Muzillac', '56', GeoPoint::create(47.55, -2.48),
        Edition::create('2027-02-21', RegistrationStatus::OPEN, null, null, [RaceEvent::create('28 km', 28000, null, RaceKind::TRAIL, null, null)]),
        new DateTimeImmutable('2026-12-26T10:00:00+00:00'),
    );
    $this->races->save($race, $race->releaseEvents());
    $this->attach = fn (StubElevationLookup $lookup = new StubElevationLookup(null)) => new AttachTrackUseCase(
        $this->races, $this->tracks, $lookup, new FixedIdGenerator(['track-1', 'track-2']), FixedClock::at('2026-12-27T08:00:00+00:00'),
    );
});

describe('Feature: Attaching the GPX of an event', function (): void {
    it('measures the course and its D+ from the GPX elevations', function (): void {
        // Up 50 m, down 30 m, up 20 m — with 1 m jitter that must not count.
        $profile = [0, 10, 9, 20, 30, 40, 50, 49, 50, 40, 30, 20, 21, 20, 30, 40];
        $track = ($this->attach)()->execute(new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(count($profile), fn (int $i): float => (float) $profile[$i])));

        expect($track->elevationGainMeters)->toBe(70)
            ->and($track->distanceMeters)->toBeGreaterThan(1600)->toBeLessThan(1700)
            ->and($track->points[0])->toBe(['d' => 0, 'e' => 0, 'lat' => 47.55, 'lon' => -2.48])
            ->and($this->tracks->ofEdition(TRACKED_RACE, '2027-02-21'))->toHaveCount(1);
    });

    it('fills in ground elevation when the GPX has none', function (): void {
        $lookup = new StubElevationLookup([10.0, 20.0, 30.0]);
        $track = ($this->attach)($lookup)->execute(new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(5)));

        expect($lookup->asked)->toHaveCount(1)
            ->and($track->elevationGainMeters)->toBe(30); // 10→30, then 10→20
    });

    it('keeps the course without D+ when elevation cannot be found', function (): void {
        $track = ($this->attach)()->execute(new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(5)));

        expect($track->elevationGainMeters)->toBeNull()->and($track->points)->toHaveCount(5);
    });

    it('keeps a light profile of a long GPX', function (): void {
        $track = ($this->attach)()->execute(new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(2000, fn (int $i): float => 0.0)));

        expect(count($track->points))->toBeLessThanOrEqual(RouteProfile::MAX_POINTS + 1)
            ->and($track->points[count($track->points) - 1]['d'])->toBe($track->distanceMeters);
    });

    it('replaces the track already attached to the event', function (): void {
        ($this->attach)()->execute(new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(3)));
        ($this->attach)()->execute(new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(4)));

        expect($this->tracks->ofEdition(TRACKED_RACE, '2027-02-21'))->toHaveCount(1);
    });

    it('rejects an unknown edition, an unknown event and an empty GPX', function (AttachTrackInput $input, RaceCatalogErrorCode $code): void {
        expect(fn () => ($this->attach)()->execute($input))->toThrow(fn (TrackRejected $e) => expect($e->code())->toBe($code->value));
    })->with([
        'edition' => [fn () => new AttachTrackInput(TRACKED_RACE, '2030-01-01', 28000, northLine(3)), RaceCatalogErrorCode::RACE_NOT_FOUND],
        'event' => [fn () => new AttachTrackInput(TRACKED_RACE, '2027-02-21', 14000, northLine(3)), RaceCatalogErrorCode::EVENT_NOT_FOUND],
        'empty' => [fn () => new AttachTrackInput(TRACKED_RACE, '2027-02-21', 28000, northLine(1)), RaceCatalogErrorCode::TRACK_EMPTY],
    ]);
});

describe('Feature: Removing a track', function (): void {
    it('removes the track of that event only, and says when there is none', function (): void {
        $tracks = new Tests\Support\Fakes\InMemoryRaceTrackRepository();
        $points = [['lat' => 47.5, 'lon' => -2.4, 'ele' => 1.0], ['lat' => 47.51, 'lon' => -2.4, 'ele' => 5.0]];
        $tracks->save(Cadence\RaceCatalog\Domain\Model\RaceTrack::attach('t-14', 'race-1', '2027-02-21', 14000, $points, new DateTimeImmutable()));
        $tracks->save(Cadence\RaceCatalog\Domain\Model\RaceTrack::attach('t-28', 'race-1', '2027-02-21', 28000, $points, new DateTimeImmutable()));
        $remove = new Cadence\RaceCatalog\Application\UseCase\RemoveTrack\RemoveTrackUseCase($tracks);

        $remove->execute('race-1', '2027-02-21', 28000);

        expect(array_map(static fn ($t) => $t->id, $tracks->ofEdition('race-1', '2027-02-21')))->toBe(['t-14'])
            ->and(fn () => $remove->execute('race-1', '2027-02-21', 28000))
            ->toThrow(fn (Cadence\RaceCatalog\Domain\Exception\TrackRejected $e) => expect($e->code())->toBe('RACE_CATALOG_TRACK_NOT_FOUND'));
    });
});

describe('Rule: a dense GPX does not count its altitude noise as climbing', function (): void {
    it('reads one steady 200 m climb, whatever the ±2 m jitter of a point every 10 m', function (): void {
        $route = [];
        for ($i = 0; $i <= 400; ++$i) { // 4 km, a point every ~10 m
            $route[] = ['lat' => 47.0 + $i * 0.00009, 'lon' => -2.0, 'ele' => 100 + $i * 0.5 + [0, 2, -2, 1, -1][$i % 5]];
        }

        $track = Cadence\RaceCatalog\Domain\Model\RaceTrack::attach('t', 'r', '2027-01-01', 4000, $route, new DateTimeImmutable('2026-12-27'));

        expect($track->elevationGainMeters)->toBeGreaterThanOrEqual(195)->toBeLessThanOrEqual(205);
    });
});
