<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Geo;

use Cadence\RaceCatalog\Application\Port\ElevationLookup;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/** IGN Géoplateforme altimetry (RGE ALTI, free, no key). */
final class GeoplateformeElevation implements ElevationLookup
{
    public const ENDPOINT = 'https://data.geopf.fr/altimetrie/1.0/calcul/alti/rest/elevation.json';

    /** Points per request, to keep the URL short. */
    private const BATCH = 100;

    public function __construct(private readonly Http $http)
    {
    }

    public function elevations(array $points): ?array
    {
        $all = [];
        try {
            foreach (array_chunk($points, self::BATCH) as $batch) {
                $answer = $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(20)->get(self::ENDPOINT, [
                    'lon' => implode('|', array_map(static fn (array $p): string => (string) round($p['lon'], 6), $batch)),
                    'lat' => implode('|', array_map(static fn (array $p): string => (string) round($p['lat'], 6), $batch)),
                    'resource' => 'ign_rge_alti_wld',
                    'zonly' => 'true',
                ])->throw()->json('elevations');
                if (! is_array($answer) || count($answer) !== count($batch)) {
                    return null;
                }
                foreach ($answer as $e) {
                    // -99999 = no data (sea, abroad).
                    if (! is_numeric($e) || (float) $e < -1000) {
                        return null;
                    }
                    $all[] = (float) $e;
                }
            }
        } catch (Throwable) {
            return null;
        }

        return $all;
    }
}
