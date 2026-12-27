<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fakes\FixedClock;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    $this->record = fn (string $date) => app(RecordListingUseCase::class)->execute(new RecordListingInput(
        'KLIKEGO', "k-{$date}", "Course du {$date}", 'Muzillac', '56', 47.5536, -2.4806, $date, null, null, 'OPEN', [new RaceEventInput('10 km', 10000, null, 'ROAD', null, null)],
    ))->raceId;
});

describe('Feature: Race-day weather', function (): void {
    it('gives the normals at that date for a race months away, read once per place', function (): void {
        $days = [];
        foreach (range(2016, 2025) as $y) {
            foreach (['04-01', '04-04', '04-07'] as $d) {
                $days[] = "{$y}-{$d}";
            }
        }
        Http::fake(['archive-api.open-meteo.com/*' => Http::response(['daily' => [
            'time' => $days,
            'temperature_2m_max' => array_fill(0, count($days), 26.0),
            'temperature_2m_min' => array_fill(0, count($days), 9.0),
            'precipitation_sum' => array_fill(0, count($days), 0.0),
            'wind_speed_10m_max' => array_fill(0, count($days), 12.0),
        ]])]);
        $id = ($this->record)('2027-04-04');

        $this->getJson("/races/{$id}/2027-04-04/weather")->assertOk()
            ->assertJsonPath('weather.kind', 'NORMALS')
            ->assertJsonPath('weather.tMax', 26)
            ->assertJsonPath('weather.years', 10)
            ->assertJsonCount(1, 'weather.advice');
        $this->getJson("/races/{$id}/2027-04-04/weather")->assertOk();

        Http::assertSentCount(1);
    });

    it('gives the forecast within 15 days, and nothing when the weather service is down', function (): void {
        Http::fake(['api.open-meteo.com/*' => Http::response(['daily' => [
            'time' => ['2027-01-03'], 'temperature_2m_max' => [7.5], 'temperature_2m_min' => [1.0], 'precipitation_sum' => [6.2],
            'precipitation_probability_max' => [80], 'wind_speed_10m_max' => [22.0],
        ]]), 'archive-api.open-meteo.com/*' => Http::response('down', 503)]);
        $soon = ($this->record)('2027-01-03');
        $later = ($this->record)('2027-05-02');

        $this->getJson("/races/{$soon}/2027-01-03/weather")->assertJsonPath('weather.kind', 'FORECAST')->assertJsonPath('weather.rainChance', 80)->assertJsonCount(2, 'weather.advice');
        $this->getJson("/races/{$later}/2027-05-02/weather")->assertExactJson(['weather' => null]);
    });
});
