<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\Port\AthleteRun;
use Cadence\RaceCatalog\Application\UseCase\RecordParticipation\RecordParticipationInput;
use Cadence\RaceCatalog\Application\UseCase\RecordParticipation\RecordParticipationUseCase;
use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\RaceCatalog\Domain\Enum\RegistrationStatus;
use Cadence\RaceCatalog\Domain\Exception\ParticipationRejected;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Model\Edition;
use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\Model\RaceEvent;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\RaceCatalog\Domain\ValueObject\SourceRef;
use Cadence\Shared\Domain\TenantId;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryParticipationRepository;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\StubAthleteRuns;

const RAN_RACE = '01900000-0000-7000-8000-0000000000b1';

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->participations = new InMemoryParticipationRepository();
    $race = Race::discover(
        RaceId::fromString(RAN_RACE), SourceRef::of('KLIKEGO', 'k-9'), 'Trail de la Vilaine', 'Muzillac', '56', GeoPoint::create(47.55, -2.48),
        Edition::create('2026-02-22', RegistrationStatus::CLOSED, null, null, [RaceEvent::create('28 km', 28000, 640, RaceKind::TRAIL, null, null)]),
        new DateTimeImmutable('2026-01-10T10:00:00+00:00'),
    );
    $race->recordListing(SourceRef::of('KLIKEGO', 'k-9'), Edition::create('2027-02-21', RegistrationStatus::OPEN, null, null, []), new DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    $this->races->save($race, $race->releaseEvents());
    $this->me = TenantId::fromString('tenant-thomas');
    $this->runs = new StubAthleteRuns([
        'tenant-thomas' => [new AthleteRun('run-race', '2026-02-22', 28310, 9672, 655, []), new AthleteRun('run-old', '2025-11-02', 10000, 2700, 40, [])],
        'tenant-other' => [new AthleteRun('run-theirs', '2026-02-22', 28000, 12000, 600, [])],
    ]);
    $this->record = fn (string $activity, string $date = '2026-02-22', ?int $event = 28000, ?TenantId $tenant = null) => (new RecordParticipationUseCase(
        $this->races, $this->participations, $this->runs, new FixedIdGenerator(['p-1', 'p-2']), FixedClock::at('2026-12-27T10:00:00+00:00'),
    ))->execute(new RecordParticipationInput($tenant ?? $this->me, RAN_RACE, $date, $event, $activity));
});

describe('Feature: "J\'y ai participé"', function (): void {
    it('records my run as my race on a past edition', function (): void {
        $p = ($this->record)('run-race');

        expect($p->toSnapshot())->toMatchArray(['tenant_id' => 'tenant-thomas', 'race_id' => RAN_RACE, 'edition_date' => '2026-02-22', 'event_distance_meters' => 28000, 'activity_id' => 'run-race'])
            ->and($this->participations->ofRace($this->me, RAN_RACE))->toHaveCount(1);
    });

    it('replaces my participation in the same edition', function (): void {
        ($this->record)('run-race');
        ($this->record)('run-race');

        expect($this->participations->store)->toHaveCount(1);
    });

    it('keeps each athlete\'s participations to themselves', function (): void {
        ($this->record)('run-race');

        expect($this->participations->ofRace(TenantId::fromString('tenant-other'), RAN_RACE))->toBe([]);
    });

    it('refuses what cannot be my race', function (string $activity, string $date, ?int $event, RaceCatalogErrorCode $code): void {
        expect(fn () => ($this->record)($activity, $date, $event))->toThrow(fn (ParticipationRejected $e) => expect($e->code())->toBe($code->value));
    })->with([
        'an edition not run yet' => ['run-race', '2027-02-21', null, RaceCatalogErrorCode::EDITION_NOT_PAST],
        'an unknown edition' => ['run-race', '2024-02-25', 28000, RaceCatalogErrorCode::RACE_NOT_FOUND],
        'an event the edition does not have' => ['run-race', '2026-02-22', 14000, RaceCatalogErrorCode::EVENT_NOT_FOUND],
        'someone else\'s run' => ['run-theirs', '2026-02-22', 28000, RaceCatalogErrorCode::ACTIVITY_NOT_FOUND],
        'a run of another day' => ['run-old', '2026-02-22', 28000, RaceCatalogErrorCode::ACTIVITY_DATE_MISMATCH],
    ]);
});
