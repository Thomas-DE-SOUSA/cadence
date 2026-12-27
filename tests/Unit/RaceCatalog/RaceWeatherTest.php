<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Service\RaceWeather;

describe('Rule: race-day weather is the forecast when close, the normals otherwise', function (): void {
    it('averages past years around the date (± 3 days)', function (): void {
        $history = [];
        foreach (['2023', '2024'] as $i => $year) {
            foreach (['10-01', '10-04', '10-07', '10-08'] as $day) {
                $history[] = ['date' => "{$year}-{$day}", 'tMax' => 18.0 + $i * 2, 'tMin' => 8.0, 'rainMm' => $day === '10-04' ? 5.0 : 0.0, 'wind' => 20.0];
            }
        }
        $history[] = ['date' => '2024-10-05', 'tMax' => null, 'tMin' => null, 'rainMm' => null, 'wind' => null];

        expect(RaceWeather::normals($history)['10-04'])->toBe(['tMax' => 19.0, 'tMin' => 8.0, 'rainChance' => 33, 'wind' => 20.0, 'years' => 2])
            ->and(RaceWeather::normals($history))->not->toHaveKey('06-01');
    });

    it('forecasts only within 15 days', function (): void {
        expect(RaceWeather::forecastable('2027-01-10', '2026-12-27'))->toBeTrue()
            ->and(RaceWeather::forecastable('2027-01-11', '2026-12-27'))->toBeFalse()
            ->and(RaceWeather::forecastable('2026-12-26', '2026-12-27'))->toBeFalse();
    });

    it('turns heat, cold, rain and wind into advice', function (): void {
        expect(RaceWeather::advice(27, 15, 10, 10))->toHaveCount(1)
            ->and(RaceWeather::advice(8, 1, 60, 35))->toHaveCount(3)
            ->and(RaceWeather::advice(15, 8, 20, 15))->toBe([]);
    });
});
