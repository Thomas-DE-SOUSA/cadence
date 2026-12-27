<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectRaceInput;
use Cadence\RaceCatalog\Application\UseCase\CorrectRace\CorrectRaceUseCase;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Application\UseCase\TidyCityNames\TidyCityNamesUseCase;
use Cadence\RaceCatalog\Domain\Event\RaceCityRenamed;
use Cadence\RaceCatalog\Domain\Service\CityName;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryParticipationRepository;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\InMemoryRaceTrackRepository;
use Tests\Support\Fakes\RecordingAuditTrail;
use Tests\Support\Fakes\RecordingEventPublisher;
use Tests\Support\Fakes\StubGeocoder;

describe('Town names', function (): void {
    it('takes the official name when it is clearly the same town', function (string $source, ?string $official, string $shown): void {
        expect(CityName::preferred($source, $official))->toBe($shown);
    })->with([
        'abbreviated saint' => ['St brieuc', 'Saint-Brieuc', 'Saint-Brieuc'],
        'sainte' => ['Ste marie', 'Sainte-Marie', 'Sainte-Marie'],
        'apostrophe and accents' => ['L etang la ville', "L'Étang-la-Ville", "L'Étang-la-Ville"],
        'lower case' => ['paris', 'Paris', 'Paris'],
        'arrondissement' => ['Paris 13eme arrondissement', 'Paris 13e Arrondissement', 'Paris 13e Arrondissement'],
        'cut short by the source' => ['Noyal chatillon sur seich', 'Noyal-Châtillon-sur-Seiche', 'Noyal-Châtillon-sur-Seiche'],
        'another town: kept' => ['Graces', 'Grâce-Uzel', 'Graces'],
        'short names must match exactly' => ['Rieux', 'Rioux', 'Rieux'],
        'no official name: case tidied' => ['MUZILLAC', null, 'Muzillac'],
        'no official name: mixed case kept' => ['Le Quillio', null, 'Le Quillio'],
    ]);
});

describe('Feature: Tidying the towns of the catalogue', function (): void {
    beforeEach(function (): void {
        $this->races = new InMemoryRaceRepository();
        $this->clock = FixedClock::at('2026-12-27T10:00:00+00:00');
        $this->geocoder = new StubGeocoder(['St brieuc' => [48.51, -2.76, 'Saint-Brieuc'], 'Graces' => [48.55, -3.18, 'Grâce-Uzel'], 'Saint-Brieuc' => [48.51, -2.76, 'Saint-Brieuc']]);
        $record = new RecordListingUseCase($this->races, new FixedIdGenerator(['01900000-0000-7000-8000-0000000000e1', '01900000-0000-7000-8000-0000000000e2']), $this->clock, new RecordingEventPublisher(), new RecordingAuditTrail());
        foreach ([['k-1', 'Corrida de la Baie', 'St brieuc'], ['k-2', 'Trail de Grâces', 'Graces']] as [$id, $name, $city]) {
            $record->execute(new RecordListingInput('KLIKEGO', $id, $name, $city, '22', 48.5, -2.8, '2027-03-01', null, null, 'OPEN', [new RaceEventInput('', 10000, null, 'ROAD', null, null)]));
        }
        $this->publisher = new RecordingEventPublisher();
        $this->tidy = fn (bool $dry = false) => (new TidyCityNamesUseCase($this->races, $this->geocoder, $this->clock, $this->publisher, new RecordingAuditTrail()))->execute($dry);
    });

    it('renames the towns that are clearly the official one, and only those', function (): void {
        expect(($this->tidy)(true))->toBe([['from' => 'St brieuc', 'to' => 'Saint-Brieuc']])
            ->and($this->races->all()[0]->city())->toBe('St brieuc');

        expect(($this->tidy)())->toHaveCount(1)
            ->and(array_map(static fn ($r) => $r->city(), $this->races->all()))->toBe(['Saint-Brieuc', 'Graces'])
            ->and($this->publisher->published[0])->toBeInstanceOf(RaceCityRenamed::class)
            ->and(($this->tidy)())->toBe([]);
    });

    it('leaves a town corrected by hand alone', function (): void {
        (new CorrectRaceUseCase($this->races, new StubGeocoder(['St brieuc' => [48.51, -2.76]]), new InMemoryRaceTrackRepository(), new InMemoryParticipationRepository(), $this->clock, new RecordingEventPublisher(), new RecordingAuditTrail(), new \Tests\Support\Fakes\InMemoryRaceFollowRepository()))
            ->execute(new CorrectRaceInput('01900000-0000-7000-8000-0000000000e1', '2027', ['city' => 'St brieuc'], [], null));

        expect(($this->tidy)())->toBe([]);
    });
});
