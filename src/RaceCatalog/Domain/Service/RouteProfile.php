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

    /** The D+ is read on the elevation every this many metres along the course… */
    private const SAMPLE_METERS = 20;

    /** Only courses with points closer than this (median) are smoothed: sparse ones carry no noise. */
    private const DENSE_METERS = 50;

    /** …averaged over this many samples (100 m). */
    private const SMOOTHING_SAMPLES = 5;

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
            'elevationGainMeters' => $known ? self::gain(self::smoothed(array_map(static fn (array $p): float => (float) $p['ele'], $points), $cumulative)) : null,
            'points' => $profile,
        ];
    }

    /**
     * The elevation every SAMPLE_METERS along the course, averaged over SMOOTHING_SAMPLES: dense GPX
     * (a point every few metres) otherwise count their altitude noise as climbing, +25 to +35 %.
     * Checked against Tracedetrail's published D+ (1837/1837, 2837/2833, 3851/3813).
     *
     * @param list<float> $elevations
     * @param list<int>   $cumulative distance from the start of each point, in metres
     *
     * @return list<float>
     */
    private static function smoothed(array $elevations, array $cumulative): array
    {
        $gaps = [];
        for ($i = 1, $n = count($cumulative); $i < $n; ++$i) {
            $gaps[] = $cumulative[$i] - $cumulative[$i - 1];
        }
        sort($gaps);
        if ($gaps[intdiv(count($gaps), 2)] >= self::DENSE_METERS) {
            return $elevations; // a sparse course (drawn by hand) carries no GPS noise
        }

        $samples = [];
        $j = 0;
        $last = count($elevations) - 1;
        for ($at = 0; $at <= $cumulative[$last]; $at += self::SAMPLE_METERS) {
            while ($j < $last - 1 && $cumulative[$j + 1] < $at) {
                ++$j;
            }
            $span = $cumulative[$j + 1] - $cumulative[$j];
            $ratio = $span > 0 ? min(1.0, max(0.0, ($at - $cumulative[$j]) / $span)) : 0.0;
            $samples[] = $elevations[$j] + $ratio * ($elevations[$j + 1] - $elevations[$j]);
        }
        $samples[] = $elevations[$last];

        $half = intdiv(self::SMOOTHING_SAMPLES, 2);
        $n = count($samples);
        $out = [];
        for ($i = 0; $i < $n; ++$i) {
            $window = array_slice($samples, max(0, $i - $half), min($n, $i + $half + 1) - max(0, $i - $half));
            $out[] = array_sum($window) / count($window);
        }

        return $out;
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
