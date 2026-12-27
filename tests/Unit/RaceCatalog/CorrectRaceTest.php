<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectedEventInput;
use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectRaceInput;
use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectRaceUseCase;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Domain\Event\RaceCorrected;
use Cadence\RaceCatalog\Domain\Exception\CorrectionRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Participation;
use Cadence\RaceCatalog\Domain\Model\RaceTrack;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Domain\TenantId;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryParticipationRepository;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\InMemoryRaceTrackRepository;
use Tests\Support\Fakes\RecordingAuditTrail;
use Tests\Support\Fakes\RecordingEventPublisher;
use Tests\Support\Fakes\StubGeocoder;

const CORRECTED_RACE = '01900000-0000-7000-8000-0000000000c1';

/** The Klikego listing of the Vilaine trail, as the nightly sync reads it. */
function klikegoVilaine(string $date = '2027-02-21', array $events = [[14000, null], [28000, 600]]): RecordListingInput
{
    return new RecordListingInput('KLIKEGO', 'k-vil', 'Trail de la Vilaine', 'muzillac', '56', 47.5536, -2.4806, $date, null,
        'https://www.klikego.com/inscription/vilaine', 'OPEN',
        array_map(static fn (array $e): RaceEventInput => new RaceEventInput('', $e[0], $e[1], 'TRAIL', null, null), $events));
}

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->tracks = new InMemoryRaceTrackRepository();
    $this->participations = new InMemoryParticipationRepository();
    $this->publisher = new RecordingEventPublisher();
    $this->clock = FixedClock::at('2026-12-27T10:00:00+00:00');
    $this->sync = fn (RecordListingInput $l) => (new RecordListingUseCase($this->races, new FixedIdGenerator([CORRECTED_RACE]), $this->clock, new RecordingEventPublisher(), new RecordingAuditTrail()))->execute($l);
    ($this->sync)(klikegoVilaine());
    $this->correct = fn (CorrectRaceInput $in) => (new CorrectRaceUseCase(
        $this->races, new StubGeocoder(['Muzillac' => [47.5536, -2.4806], 'Ambon' => [47.5531, -2.5567]]), $this->tracks, $this->participations, $this->clock, $this->publisher, new RecordingAuditTrail(), new \Tests\Support\Fakes\InMemoryRaceFollowRepository(),
    ))->execute($in);
    $this->race = fn () => $this->races->ofId(RaceId::fromString(CORRECTED_RACE));
});

describe('Feature: Correcting a race by hand', function (): void {
    it('fixes the race and its edition, and says which fields are now locked', function (): void {
        ($this->correct)(new CorrectRaceInput(CORRECTED_RACE, '2027', ['city' => 'Ambon'], ['official_url' => 'https://trail-vilaine.example/'], [
            new CorrectedEventInput('Le petit', 14000, 280),
            new CorrectedEventInput('Le grand', 29000, 650),
        ]));

        $race = ($this->race)();
        $edition = $race->editions()[0];
        expect($race->city())->toBe('Ambon')
            ->and($race->location()->longitude)->toBe(-2.5567)
            ->and($edition->officialUrl)->toBe('https://trail-vilaine.example/')
            ->and(array_map(static fn ($e) => [$e->name, $e->distanceMeters, $e->elevationGainMeters, $e->kind->value], $edition->events))
            ->toBe([['Le petit', 14000, 280, 'TRAIL'], ['Le grand', 29000, 650, 'TRAIL']])
            ->and($race->lockedFields('2027'))->toBe(['city', 'official_url', 'events'])
            ->and($this->publisher->published[0])->toBeInstanceOf(RaceCorrected::class);
    });

    it('is not undone by the next sync — the rest still follows the sources', function (): void {
        ($this->correct)(new CorrectRaceInput(CORRECTED_RACE, '2027', ['name' => 'Trail de la Vilaine (Muzillac)'], ['date' => '2027-02-28'], [new CorrectedEventInput('28 km', 28000, 700)]));

        ($this->sync)(new RecordListingInput('KLIKEGO', 'k-vil', 'Trail de la Vilaine', 'muzillac', '56', 47.5536, -2.4806, '2027-02-21', null,
            'https://www.klikego.com/inscription/vilaine-2', 'FULL', [new RaceEventInput('', 14000, 300, 'TRAIL', null, null), new RaceEventInput('', 42000, null, 'TRAIL', null, null)]));

        $race = ($this->race)();
        $edition = $race->editions()[0];
        expect($race->name())->toBe('Trail de la Vilaine (Muzillac)')
            ->and($edition->date)->toBe('2027-02-28')
            ->and(array_map(static fn ($e) => [$e->distanceMeters, $e->elevationGainMeters], $edition->events))->toBe([[28000, 700]])
            ->and($edition->registration->value)->toBe('FULL')
            ->and($edition->registrationUrl)->toBe('https://www.klikego.com/inscription/vilaine-2');
    });

    it('carries the edition\'s tracks and participations to the corrected date', function (): void {
        ($this->sync)(klikegoVilaine('2026-02-22'));
        $this->tracks->save(RaceTrack::attach('t-1', CORRECTED_RACE, '2026-02-22', 28000, [['lat' => 47.5, 'lon' => -2.4, 'ele' => 1.0], ['lat' => 47.51, 'lon' => -2.4, 'ele' => 5.0]], new DateTimeImmutable()));
        $this->participations->save(Participation::fromSnapshot(['id' => 'p-1', 'tenant_id' => 'tenant-thomas', 'race_id' => CORRECTED_RACE, 'edition_date' => '2026-02-22', 'event_distance_meters' => 28000, 'activity_id' => 'a-1', 'recorded_at' => '2026-03-01T10:00:00+00:00']));

        ($this->correct)(new CorrectRaceInput(CORRECTED_RACE, '2026', [], ['date' => '2026-02-23'], null));

        expect($this->tracks->ofEdition(CORRECTED_RACE, '2026-02-23'))->toHaveCount(1)
            ->and($this->participations->ofRace(TenantId::fromString('tenant-thomas'), CORRECTED_RACE)[0]->editionDate)->toBe('2026-02-23');
    });

    it('changes nothing and says nothing when the values are already right', function (): void {
        ($this->correct)(new CorrectRaceInput(CORRECTED_RACE, '2027', [], ['registration_url' => 'https://www.klikego.com/inscription/vilaine'], null));
        $this->publisher->published = [];

        ($this->correct)(new CorrectRaceInput(CORRECTED_RACE, '2027', [], ['registration_url' => 'https://www.klikego.com/inscription/vilaine'], null));

        expect($this->publisher->published)->toBe([]);
    });

    it('refuses a wrong correction', function (CorrectRaceInput $input, RaceCatalogErrorCode $code): void {
        expect(fn () => ($this->correct)($input))->toThrow(fn (CorrectionRejected $e) => expect($e->code())->toBe($code->value));
    })->with([
        'no such edition' => [fn () => new CorrectRaceInput(CORRECTED_RACE, '2031', ['name' => 'X'], [], null), RaceCatalogErrorCode::RACE_NOT_FOUND],
        'an empty name' => [fn () => new CorrectRaceInput(CORRECTED_RACE, '2027', ['name' => '  '], [], null), RaceCatalogErrorCode::CORRECTION_INVALID],
        'a date in another year' => [fn () => new CorrectRaceInput(CORRECTED_RACE, '2027', [], ['date' => '2028-01-02'], null), RaceCatalogErrorCode::CORRECTION_INVALID],
        'a link that is not one' => [fn () => new CorrectRaceInput(CORRECTED_RACE, '2027', [], ['official_url' => 'javascript:alert(1)'], null), RaceCatalogErrorCode::CORRECTION_INVALID],
        'an event without distance' => [fn () => new CorrectRaceInput(CORRECTED_RACE, '2027', [], [], [new CorrectedEventInput('?', 0, null)]), RaceCatalogErrorCode::CORRECTION_INVALID],
        'a town nobody knows' => [fn () => new CorrectRaceInput(CORRECTED_RACE, '2027', ['city' => 'Nullepart'], [], null), RaceCatalogErrorCode::CITY_UNKNOWN],
    ]);
});
