<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeGeocoder;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    config(['cadence.trailfinder.admins' => ['test@example.test']]);
    $this->listing = fn (array $events) => app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', 'k-fix', 'Trail de la Vilaine', 'muzillac', '56', 47.5536, -2.4806, '2027-02-21', null, null, 'OPEN', $events,
    ))->raceId;
    $this->raceId = ($this->listing)([new RaceEventInput('', 28000, null, 'TRAIL', null, null)]);
});

describe('Feature: "Corriger la fiche"', function (): void {
    it('saves the corrections, locks them, and follows a corrected date', function (): void {
        Http::fake([GeoplateformeGeocoder::ENDPOINT.'*' => Http::response(['features' => [[
            'geometry' => ['coordinates' => [-2.4806, 47.5536]], 'properties' => ['context' => '56, Morbihan, Bretagne'],
        ]]])]);

        $this->patch("/races/{$this->raceId}/2027-02-21", [
            'city' => 'Muzillac',
            'date' => '2027-02-28',
            'events' => [['name' => 'Le grand', 'distance_km' => '28.5', 'elevation_gain' => 650], ['name' => 'Le petit', 'distance_km' => 14, 'elevation_gain' => null]],
        ])->assertRedirect("/races/{$this->raceId}/2027-02-28")->assertSessionHas('status');

        $this->get("/races/{$this->raceId}/2027-02-28")->assertInertia(fn (Assert $p) => $p
            ->where('race.city', 'Muzillac')
            ->where('race.lockedFields', ['city', 'date', 'events'])
            ->where('race.events.0.name', 'Le petit')
            ->where('race.events.1.distanceMeters', 28500)
            ->where('race.events.1.elevationGainMeters', 650));

        // The nightly sync lists it again, with its old date and distance: nothing moves.
        ($this->listing)([new RaceEventInput('', 28000, 900, 'TRAIL', null, null)]);
        expect(json_decode((string) DB::table('races')->value('editions'), true)[0])->toMatchArray(['date' => '2027-02-28'])
            ->and(json_decode((string) DB::table('races')->value('editions'), true)[0]['events'][1]['elevation_gain_meters'])->toBe(650);
    });

    it('turns a wrong value away, and anyone but the catalogue admins', function (): void {
        $this->patch("/races/{$this->raceId}/2027-02-21", ['date' => '2028-03-01'])->assertSessionHasErrors('correction');
        $this->patch("/races/{$this->raceId}/2027-02-21", ['events' => [['distance_km' => 0]]])->assertSessionHasErrors('events.0.distance_km');

        config(['cadence.trailfinder.admins' => []]);
        $this->patch("/races/{$this->raceId}/2027-02-21", ['name' => 'Autre'])->assertForbidden();
    });
});
