<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Http\Controller;

use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Port\WeatherSource;
use Cadence\RaceCatalog\Domain\Service\RaceWeather;
use Cadence\RaceCatalog\Domain\ValueObject\RaceId;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\JsonResponse;

/** GET /races/{raceId}/{date}/weather — race-day forecast when close, else the normals at that date. */
final class RaceWeatherController
{
    public function __construct(private readonly RaceRepository $races, private readonly WeatherSource $weather, private readonly Clock $clock)
    {
    }

    public function __invoke(string $raceId, string $date): JsonResponse
    {
        $race = $this->races->ofId(RaceId::fromString($raceId));
        $today = $this->clock->now()->format('Y-m-d');
        if ($race === null || $date < $today) {
            return response()->json(['weather' => null]);
        }
        if (RaceWeather::forecastable($date, $today) && ($f = $this->weather->forecast($race->location(), $date)) !== null) {
            $rainChance = $f['rainChance'] ?? ($f['rainMm'] >= 1.0 ? 70 : 10);

            return response()->json(['weather' => [
                'kind' => 'FORECAST', ...$f, 'rainChance' => $rainChance,
                'advice' => RaceWeather::advice($f['tMax'], $f['tMin'], $rainChance, $f['wind']),
            ]]);
        }
        $n = $this->weather->normal($race->location(), substr($date, 5));

        return response()->json(['weather' => $n === null ? null : [
            'kind' => 'NORMALS', ...$n,
            'advice' => RaceWeather::advice($n['tMax'], $n['tMin'], $n['rainChance'], $n['wind']),
        ]]);
    }
}
