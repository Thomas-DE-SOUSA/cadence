<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Geo;

/**
 * The points of a course GPX: a recorded track (<trkpt>) or a planned route
 * (<rtept>), elevation when the file has it.
 */
final class GpxRoute
{
    /** @return list<array{lat: float, lon: float, ele: ?float}> */
    public static function points(string $xml): array
    {
        $points = [];
        foreach (['trkpt', 'rtept'] as $tag) {
            preg_match_all('#<(?:\w+:)?'.$tag.'\b([^>]*?)(?:/>|>(.*?)</(?:\w+:)?'.$tag.'>)#s', $xml, $m, PREG_SET_ORDER);
            foreach ($m as $p) {
                $lat = self::attribute($p[1], 'lat');
                $lon = self::attribute($p[1], 'lon');
                if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) {
                    continue;
                }
                $ele = preg_match('#<(?:\w+:)?ele>\s*(-?[\d.]+)\s*<#', $p[2] ?? '', $e) === 1 ? (float) $e[1] : null;
                $points[] = ['lat' => $lat, 'lon' => $lon, 'ele' => $ele];
            }
            if ($points !== []) {
                return $points; // a track wins over a route in the same file
            }
        }

        return [];
    }

    private static function attribute(string $attributes, string $name): ?float
    {
        return preg_match('#\b'.$name.'\s*=\s*["\'](-?[\d.]+)["\']#', $attributes, $m) === 1 ? (float) $m[1] : null;
    }
}
