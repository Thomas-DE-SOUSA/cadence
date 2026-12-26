<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/** Ground elevation for points of a course whose GPX has none (drawn on a map, not recorded). */
interface ElevationLookup
{
    /**
     * @param list<array{lat: float, lon: float}> $points
     *
     * @return list<float>|null one elevation (m) per point, in order; null when unavailable
     */
    public function elevations(array $points): ?array;
}
