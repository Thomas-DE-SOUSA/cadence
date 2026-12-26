<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/** Knows the towns it is given, nothing else. */
final class StubGeocoder implements Geocoder
{
    /** @param array<string, array{0: float, 1: float}> $towns city → [lat, lon] */
    public function __construct(private readonly array $towns = [])
    {
    }

    public function municipality(string $city, ?string $department): ?GeoPoint
    {
        return isset($this->towns[$city]) ? GeoPoint::create(...$this->towns[$city]) : null;
    }

    public function suggest(string $query, int $limit = 5): array
    {
        return [];
    }
}
