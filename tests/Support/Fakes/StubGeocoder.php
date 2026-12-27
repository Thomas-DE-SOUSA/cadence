<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\Municipality;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/** Knows the towns it is given, nothing else. */
final class StubGeocoder implements Geocoder
{
    /** @param array<string, array{0: float, 1: float, 2?: string}> $towns city → [lat, lon, official name] */
    public function __construct(private readonly array $towns = [])
    {
    }

    public function municipality(string $city, ?string $department): ?Municipality
    {
        $t = $this->towns[$city] ?? null;

        return $t === null ? null : new Municipality(GeoPoint::create($t[0], $t[1]), $t[2] ?? null);
    }

    public function suggest(string $query, int $limit = 5): array
    {
        return [];
    }
}
