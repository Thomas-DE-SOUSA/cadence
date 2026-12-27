<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Application\Port;

/** Positions a French town (sources often give a town, not coordinates). */
interface Geocoder
{
    /** The municipality (centre, official name), or null when it cannot be found. */
    public function municipality(string $city, ?string $department): ?Municipality;

    /**
     * Places matching what the athlete is typing (address, town), best first.
     *
     * @return list<array{label: string, latitude: float, longitude: float}>
     */
    public function suggest(string $query, int $limit = 5): array;
}
