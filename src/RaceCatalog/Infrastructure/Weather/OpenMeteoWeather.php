<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Weather;

use Cadence\RaceCatalog\Domain\Port\WeatherSource;
use Cadence\RaceCatalog\Domain\Service\RaceWeather;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Cadence\Shared\Clock\Clock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Open-Meteo (free, no key, CC BY 4.0 — credited on the race page). The ten past
 * years of a place are read once and kept as normals for 180 days; forecasts for 3 h.
 *
 * @phpstan-import-type Day from RaceWeather
 * @phpstan-import-type Normal from RaceWeather
 */
final class OpenMeteoWeather implements WeatherSource
{
    private const DAILY = 'temperature_2m_max,temperature_2m_min,precipitation_sum,wind_speed_10m_max';

    public function __construct(private readonly Clock $clock)
    {
    }

    public function forecast(GeoPoint $at, string $date): ?array
    {
        return Cache::remember('weather:forecast:'.self::place($at).":{$date}", 3 * 3600, function () use ($at, $date): ?array {
            try {
                $daily = Http::timeout(10)->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $at->latitude, 'longitude' => $at->longitude, 'timezone' => 'Europe/Paris',
                    'daily' => self::DAILY.',precipitation_probability_max', 'start_date' => $date, 'end_date' => $date,
                ])->throw()->json('daily');
            } catch (Throwable) {
                return null;
            }
            if (! is_array($daily) || ! isset($daily['temperature_2m_max'][0], $daily['temperature_2m_min'][0])) {
                return null;
            }

            return [
                'tMax' => (float) $daily['temperature_2m_max'][0],
                'tMin' => (float) $daily['temperature_2m_min'][0],
                'rainMm' => (float) ($daily['precipitation_sum'][0] ?? 0),
                'rainChance' => isset($daily['precipitation_probability_max'][0]) ? (int) $daily['precipitation_probability_max'][0] : null,
                'wind' => (float) ($daily['wind_speed_10m_max'][0] ?? 0),
            ];
        });
    }

    public function normal(GeoPoint $at, string $monthDay): ?array
    {
        $key = 'weather:normals:'.self::place($at);
        /** @var array<string, Normal>|null $normals */
        $normals = Cache::get($key);
        if ($normals === null) {
            $normals = $this->readNormals($at);
            if ($normals === null) {
                return null;
            }
            Cache::put($key, $normals, 180 * 86400);
        }

        return $normals[$monthDay] ?? null;
    }

    /** @return array<string, Normal>|null */
    private function readNormals(GeoPoint $at): ?array
    {
        $lastYear = (int) $this->clock->now()->format('Y') - 1;
        try {
            $daily = Http::timeout(30)->get('https://archive-api.open-meteo.com/v1/archive', [
                'latitude' => $at->latitude, 'longitude' => $at->longitude, 'timezone' => 'Europe/Paris', 'daily' => self::DAILY,
                'start_date' => ($lastYear - 9).'-01-01', 'end_date' => "{$lastYear}-12-31",
            ])->throw()->json('daily');
        } catch (Throwable) {
            return null;
        }
        if (! is_array($daily) || ! is_array($daily['time'] ?? null)) {
            return null;
        }
        $num = static fn (mixed $v): ?float => is_numeric($v) ? (float) $v : null;
        /** @var list<Day> $history */
        $history = [];
        foreach ($daily['time'] as $i => $date) {
            $history[] = [
                'date' => (string) $date,
                'tMax' => $num($daily['temperature_2m_max'][$i] ?? null),
                'tMin' => $num($daily['temperature_2m_min'][$i] ?? null),
                'rainMm' => $num($daily['precipitation_sum'][$i] ?? null),
                'wind' => $num($daily['wind_speed_10m_max'][$i] ?? null),
            ];
        }

        return RaceWeather::normals($history);
    }

    /** A place to 0.1° (~10 km): neighbouring races share their normals. */
    private static function place(GeoPoint $at): string
    {
        return sprintf('%.1f,%.1f', $at->latitude, $at->longitude);
    }
}
