<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\ValueObject;

use Cadence\RaceCatalog\Domain\Exception\InvalidListing;
use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;

/** A WGS84 position. */
final class GeoPoint
{
    private const EARTH_RADIUS_METERS = 6_371_000;

    private function __construct(public readonly float $latitude, public readonly float $longitude)
    {
    }

    public static function create(float $latitude, float $longitude): self
    {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw InvalidListing::because(RaceCatalogErrorCode::LOCATION_INVALID, "Invalid position {$latitude},{$longitude}.");
        }

        return new self($latitude, $longitude);
    }

    public static function fromStorage(float $latitude, float $longitude): self
    {
        return new self($latitude, $longitude);
    }

    /** Great-circle distance (haversine), in metres. */
    public function metersTo(self $other): int
    {
        $dLat = deg2rad($other->latitude - $this->latitude);
        $dLon = deg2rad($other->longitude - $this->longitude);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($other->latitude)) * sin($dLon / 2) ** 2;

        return (int) round(2 * self::EARTH_RADIUS_METERS * asin(min(1.0, sqrt($a))));
    }

    /** The lat/lon box enclosing a circle of the given radius — a cheap pre-filter before the exact distance. */
    public function boxAround(int $radiusMeters): BoundingBox
    {
        $dLat = rad2deg($radiusMeters / self::EARTH_RADIUS_METERS);
        $dLon = rad2deg($radiusMeters / (self::EARTH_RADIUS_METERS * max(0.01, cos(deg2rad($this->latitude)))));

        return new BoundingBox($this->latitude - $dLat, $this->latitude + $dLat, $this->longitude - $dLon, $this->longitude + $dLon);
    }
}
