<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

use Cadence\RaceCatalog\Domain\Exception\RaceCatalogErrorCode;
use Cadence\RaceCatalog\Domain\Exception\TrackRejected;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/**
 * The shape of a course from its points: length, D+ and a light profile for the
 * map and the elevation chart.
 */
final class RouteProfile
{
    /** A climb counts once the trace has gone this far above its last low point (filters GPS/DEM noise). */
    public const CLIMB_THRESHOLD_METERS = 3.0;

    /** Points kept for the map and the chart. */
    public const MAX_POINTS = 400;

    /**
     * @param list<array{lat: float, lon: float, ele: ?float}> $points in course order
     *
     * @return array{distanceMeters: int, elevationGainMeters: ?int, points: list<array{d: int, e: int, lat: float, lon: float}>}
     */
    public static function of(array $points): array
    {
        if (count($points) < 2) {
            throw TrackRejected::because(RaceCatalogErrorCode::TRACK_EMPTY, 'A course needs at least two points.');
        }

        $cumulative = [0];
        for ($i = 1, $n = count($points); $i < $n; ++$i) {
            $from = GeoPoint::fromStorage($points[$i - 1]['lat'], $points[$i - 1]['lon']);
            $cumulative[] = $cumulative[$i - 1] + $from->metersTo(GeoPoint::fromStorage($points[$i]['lat'], $points[$i]['lon']));
        }
        $known = ! in_array(null, array_column($points, 'ele'), true);

        $step = max(1, (int) ceil(count($points) / self::MAX_POINTS));
        $profile = [];
        foreach ($points as $i => $p) {
            if ($i % $step === 0 || $i === count($points) - 1) {
                $profile[] = ['d' => $cumulative[$i], 'e' => (int) round($p['ele'] ?? 0.0), 'lat' => round($p['lat'], 6), 'lon' => round($p['lon'], 6)];
            }
        }

        return [
            'distanceMeters' => $cumulative[count($cumulative) - 1],
            'elevationGainMeters' => $known ? self::gain(array_map(static fn (array $p): float => (float) $p['ele'], $points)) : null,
            'points' => $profile,
        ];
    }

    /** @param list<float> $elevations */
    private static function gain(array $elevations): int
    {
        $gain = 0.0;
        $low = $elevations[0];
        $high = $elevations[0];
        foreach ($elevations as $e) {
            if ($e > $high) {
                $high = $e;
            }
            if ($high - $e >= self::CLIMB_THRESHOLD_METERS) {
                // A descent confirmed: bank the climb, restart from here.
                $gain += $high - $low >= self::CLIMB_THRESHOLD_METERS ? $high - $low : 0.0;
                $low = $e;
                $high = $e;
            } elseif ($e < $low) {
                $low = $e;
                $high = $e;
            }
        }
        $gain += $high - $low >= self::CLIMB_THRESHOLD_METERS ? $high - $low : 0.0;

        return (int) round($gain);
    }
}
