<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Port;

use Cadence\RaceCatalog\Domain\Service\RaceWeather;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/**
 * The weather at a place: a day's forecast, or the normals of a day of the year.
 *
 * @phpstan-import-type Normal from RaceWeather
 * @phpstan-import-type Forecast from RaceWeather
 */
interface WeatherSource
{
    /** @return Forecast|null */
    public function forecast(GeoPoint $at, string $date): ?array;

    /** @return Normal|null */
    public function normal(GeoPoint $at, string $monthDay): ?array;
}
