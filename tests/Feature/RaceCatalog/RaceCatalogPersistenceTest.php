<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\SearchRacesInput;
use Cadence\RaceCatalog\Application\UseCase\SearchRaces\SearchRacesUseCase;
use Cadence\RaceCatalog\Domain\Enum\ListingOutcome;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-26T03:00:00+00:00'));
});

function listing(string $source, string $externalId, string $name, string $date, ?string $registrationUrl = null): RecordListingInput
{
    return new RecordListingInput($source, $externalId, $name, 'Muzillac', '56', 47.5536, -2.4806, $date, 'https://trail-vilaine.example/', $registrationUrl, 'OPEN', [
        new RaceEventInput('14 km', 14000, 280, 'TRAIL', '09:30', 1600),
        new RaceEventInput('28 km', 28000, 640, 'TRAIL', '09:00', 2400),
    ]);
}

describe('Feature: The race catalogue persists in the database', function (): void {
    it('stores a discovered race, its source reference and its outbox event', function (): void {
        $out = app(RecordListingUseCase::class)->execute(listing('FFA', 'ffa-1', 'Trail de la Vilaine', '2027-02-21'));

        expect($out->outcome)->toBe(ListingOutcome::DISCOVERED)
            ->and(DB::table('races')->where('id', $out->raceId)->value('last_edition_date'))->toBe('2027-02-21')
            ->and(DB::table('race_source_refs')->where('race_id', $out->raceId)->count())->toBe(1)
            ->and(DB::table('outbox_events')->where('aggregate_id', $out->raceId)->pluck('event_name')->all())->toBe(['race.discovered']);
    });

    it('merges a second source and a new edition into the same row, with sequential event versions', function (): void {
        $id = app(RecordListingUseCase::class)->execute(listing('FFA', 'ffa-1', 'Trail de la Vilaine', '2026-02-22'))->raceId;
        app(RecordListingUseCase::class)->execute(listing('NJUKO', 'nj-9', 'TRAIL DE LA VILAINE', '2027-02-21'));
        app(RecordListingUseCase::class)->execute(listing('NJUKO', 'nj-9', 'TRAIL DE LA VILAINE', '2027-02-21', 'https://njuko.example/vilaine'));

        $race = app(RaceRepository::class)->ofId(RaceId::fromString($id))?->toSnapshot();
        expect(DB::table('races')->count())->toBe(1)
            ->and($race['version'])->toBe(3)
            ->and(array_column($race['editions'], 'date'))->toBe(['2026-02-22', '2027-02-21'])
            ->and($race['editions'][1]['registration_url'])->toBe('https://njuko.example/vilaine')
            ->and(DB::table('outbox_events')->where('aggregate_id', $id)->orderBy('version')->pluck('version')->all())->toBe([1, 2, 3]);
    });

    it('finds the stored races around a point', function (): void {
        app(RecordListingUseCase::class)->execute(listing('FFA', 'ffa-1', 'Trail de la Vilaine', '2027-02-21'));

        $rows = app(SearchRacesUseCase::class)->execute(new SearchRacesInput(47.5531, -2.5567, 20, null, null, null, null, null, [], false, false, null));

        expect($rows)->toHaveCount(1)
            ->and($rows[0]->name)->toBe('Trail de la Vilaine')
            ->and($rows[0]->events)->toHaveCount(2);
    });
});
