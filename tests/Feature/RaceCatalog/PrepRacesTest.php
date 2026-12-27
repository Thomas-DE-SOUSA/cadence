<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

describe('Feature: Tune-up races for my goal', function (): void {
    it('lists the nearby shorter races some weeks before the goal race', function (): void {
        $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
        $record = fn (string $id, string $name, string $date, int $meters, string $kind) => app(RecordListingUseCase::class)->execute(new RecordListingInput(
            'KLIKEGO', $id, $name, 'Vannes', '56', 47.6582, -2.7608, $date, null, null, 'OPEN', [new RaceEventInput("{$meters} m", $meters, null, $kind, null, null)],
        ));
        $record('k-1', 'Les Foulées du Port', '2027-02-28', 10000, 'ROAD');
        $record('k-2', 'Semi de Vannes', '2027-03-07', 21100, 'ROAD');
        $record('k-3', 'Trail du Golfe', '2027-02-21', 15000, 'TRAIL');

        $this->getJson('/races/prep?date=2027-04-04&meters=10000&trail=0&lat=47.5531&lon=-2.5567')
            ->assertOk()
            ->assertJsonCount(1, 'races')
            ->assertJsonPath('races.0.name', 'Les Foulées du Port')
            ->assertJsonPath('races.0.weeksBefore', 5)
            ->assertJsonPath('window.to', '2027-03-21');

        $this->getJson('/races/prep?date=2027-04-04&meters=10000&trail=0')->assertUnprocessable();
    });
});
