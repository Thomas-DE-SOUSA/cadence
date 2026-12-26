<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Domain\Event\EditionPublished;
use Cadence\RaceCatalog\Domain\Event\EditionRevised;
use Cadence\RaceCatalog\Domain\Event\RaceDiscovered;
use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\FixedIdGenerator;
use Tests\Support\Fakes\InMemoryRaceRepository;
use Tests\Support\Fakes\RecordingAuditTrail;
use Tests\Support\Fakes\RecordingEventPublisher;
use Tests\Support\Fakes\ThrowingEventPublisher;

const VILAINE_ID = '01900000-0000-7000-8000-0000000000f1';
const OTHER_ID = '01900000-0000-7000-8000-0000000000f2';

beforeEach(function (): void {
    $this->races = new InMemoryRaceRepository();
    $this->publisher = new RecordingEventPublisher();
    $this->audit = new RecordingAuditTrail();
    $this->ids = new FixedIdGenerator([VILAINE_ID, OTHER_ID]);
    $this->useCase = fn ($publisher = null) => new RecordListingUseCase(
        $this->races,
        $this->ids,
        FixedClock::at('2026-12-26T03:00:00+00:00'),
        $publisher ?? $this->publisher,
        $this->audit,
    );
});

/** Trail de la Vilaine (Muzillac, 56) as the FFA calendar lists it. */
function vilaineListing(array $o = []): RecordListingInput
{
    return new RecordListingInput(
        source: $o['source'] ?? 'FFA',
        externalId: $o['externalId'] ?? 'ffa-298811',
        name: $o['name'] ?? 'Trail de la Vilaine',
        city: 'Muzillac',
        department: '56',
        latitude: $o['latitude'] ?? 47.5536,
        longitude: $o['longitude'] ?? -2.4806,
        date: $o['date'] ?? '2027-02-21',
        officialUrl: 'https://trail-vilaine.example/',
        registrationUrl: $o['registrationUrl'] ?? null,
        registrationStatus: $o['registrationStatus'] ?? 'OPEN',
        events: $o['events'] ?? [
            new RaceEventInput('14 km', 14000, 280, 'TRAIL', '09:30', 1600),
            new RaceEventInput('28 km', 28000, 640, 'TRAIL', '09:00', 2400),
        ],
    );
}

describe('Feature: Recording a race listing from a source', function (): void {
    it('discovers a new race with its edition and events', function (): void {
        $out = ($this->useCase)()->execute(vilaineListing());

        expect($out->raceId)->toBe(VILAINE_ID)
            ->and($out->outcome)->toBe(ListingOutcome::DISCOVERED);

        $s = $this->races->ofId(RaceId::fromString(VILAINE_ID))?->toSnapshot();
        expect($s['name'])->toBe('Trail de la Vilaine')
            ->and($s['latitude'])->toBe(47.5536)
            ->and($s['source_refs'])->toBe([['source' => 'FFA', 'external_id' => 'ffa-298811']])
            ->and($s['editions'])->toHaveCount(1)
            ->and($s['editions'][0]['date'])->toBe('2027-02-21')
            ->and($s['editions'][0]['events'][1])->toMatchArray(['name' => '28 km', 'distance_meters' => 28000, 'elevation_gain_meters' => 640, 'kind' => 'TRAIL']);
    });

    it('writes race.discovered to the outbox, publishes it and audits the mutation', function (): void {
        ($this->useCase)()->execute(vilaineListing());

        expect($this->races->outbox)->toHaveCount(1)
            ->and($this->races->outbox[0])->toBeInstanceOf(RaceDiscovered::class)
            ->and($this->races->outbox[0]->payload())->toMatchArray(['name' => 'Trail de la Vilaine', 'date' => '2027-02-21'])
            ->and($this->publisher->published)->toHaveCount(1)
            ->and($this->audit->entries[0]['action'])->toBe(RaceDiscovered::NAME);
    });

    it('classifies a trail of 42 km or more as an ultra', function (): void {
        ($this->useCase)()->execute(vilaineListing(['events' => [new RaceEventInput('56 km', 56000, 1500, 'TRAIL', null, null)]]));

        $s = $this->races->ofId(RaceId::fromString(VILAINE_ID))?->toSnapshot();
        expect($s['editions'][0]['events'][0]['kind'])->toBe('ULTRA');
    });

    it('recognises the same race listed again by the same source, and reports nothing changed', function (): void {
        ($this->useCase)()->execute(vilaineListing());
        $out = ($this->useCase)()->execute(vilaineListing());

        expect($out->raceId)->toBe(VILAINE_ID)
            ->and($out->outcome)->toBe(ListingOutcome::UNCHANGED)
            ->and($this->races->count())->toBe(1)
            ->and($this->races->outbox)->toHaveCount(1);
    });

    it('merges a listing from another source into the same race (same name, close by)', function (): void {
        ($this->useCase)()->execute(vilaineListing());
        $out = ($this->useCase)()->execute(vilaineListing([
            'source' => 'NJUKO', 'externalId' => 'njuko-vilaine-2027', 'name' => 'TRAIL DE LA VILAINE 2027',
            'latitude' => 47.5601, 'longitude' => -2.4702, 'registrationUrl' => 'https://njuko.example/vilaine',
        ]));

        $s = $this->races->ofId(RaceId::fromString(VILAINE_ID))?->toSnapshot();
        expect($out->outcome)->toBe(ListingOutcome::REVISED)
            ->and($this->races->count())->toBe(1)
            ->and($s['source_refs'])->toHaveCount(2)
            ->and($s['editions'][0]['registration_url'])->toBe('https://njuko.example/vilaine')
            ->and(end($this->races->outbox))->toBeInstanceOf(EditionRevised::class);
    });

    it('does not merge a homonymous race far away', function (): void {
        ($this->useCase)()->execute(vilaineListing());
        $out = ($this->useCase)()->execute(vilaineListing(['source' => 'NJUKO', 'externalId' => 'x', 'latitude' => 48.11, 'longitude' => -1.68]));

        expect($out->raceId)->toBe(OTHER_ID)->and($this->races->count())->toBe(2);
    });

    it('adds next year\'s edition to the known race', function (): void {
        ($this->useCase)()->execute(vilaineListing(['date' => '2026-02-22']));
        $out = ($this->useCase)()->execute(vilaineListing(['externalId' => 'ffa-310002']));

        $s = $this->races->ofId(RaceId::fromString(VILAINE_ID))?->toSnapshot();
        expect($out->outcome)->toBe(ListingOutcome::EDITION_ADDED)
            ->and(array_column($s['editions'], 'date'))->toBe(['2026-02-22', '2027-02-21'])
            ->and(end($this->races->outbox))->toBeInstanceOf(EditionPublished::class);
    });

    it('keeps the race saved and in the outbox when the publisher is down', function (): void {
        try {
            ($this->useCase)(new ThrowingEventPublisher())->execute(vilaineListing());
        } catch (RuntimeException) {
            // The real publisher never throws; durability is the outbox row.
        }

        expect($this->races->ofId(RaceId::fromString(VILAINE_ID)))->not->toBeNull()
            ->and($this->races->outbox)->toHaveCount(1);
    });

    it('rejects a listing without a name', function (): void {
        expect(fn () => ($this->useCase)()->execute(vilaineListing(['name' => '  '])))
            ->toThrow(fn (InvalidListing $e) => expect($e->errorCode)->toBe(RaceCatalogErrorCode::LISTING_NAME_MISSING));
    });

    it('records a listing whose distances are not known yet, and lets another source fill them', function (): void {
        ($this->useCase)()->execute(vilaineListing(['source' => 'DATATOURISME', 'externalId' => 'dt-1', 'events' => []]));
        ($this->useCase)()->execute(vilaineListing());

        $s = $this->races->ofId(RaceId::fromString(VILAINE_ID))?->toSnapshot();
        expect(array_column($s['editions'][0]['events'], 'distance_meters'))->toBe([14000, 28000]);
    });

    it('rejects an event with no distance', function (): void {
        expect(fn () => ($this->useCase)()->execute(vilaineListing(['events' => [new RaceEventInput('?', 0, null, 'ROAD', null, null)]])))
            ->toThrow(fn (InvalidListing $e) => expect($e->errorCode)->toBe(RaceCatalogErrorCode::EVENT_DISTANCE_INVALID));
    });

    it('rejects coordinates out of range', function (): void {
        expect(fn () => ($this->useCase)()->execute(vilaineListing(['latitude' => 123.0])))
            ->toThrow(fn (InvalidListing $e) => expect($e->errorCode)->toBe(RaceCatalogErrorCode::LOCATION_INVALID));
    });

    it('rejects a malformed date', function (): void {
        expect(fn () => ($this->useCase)()->execute(vilaineListing(['date' => '21/02/2027'])))
            ->toThrow(fn (InvalidListing $e) => expect($e->errorCode)->toBe(RaceCatalogErrorCode::LISTING_DATE_INVALID));
    });
});
