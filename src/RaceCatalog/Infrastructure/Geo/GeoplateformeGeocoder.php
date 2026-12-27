<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Geo;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\Municipality;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * IGN Géoplateforme geocoding (the Base Adresse Nationale, public and free).
 * Towns don't move: answers — found or not — are cached for a long time.
 */
final class GeoplateformeGeocoder implements Geocoder
{
    public const ENDPOINT = 'https://data.geopf.fr/geocodage/search';

    private const TTL_SECONDS = 60 * 60 * 24 * 180;

    public function __construct(private readonly Http $http, private readonly Cache $cache)
    {
    }

    public function municipality(string $city, ?string $department): ?Municipality
    {
        $city = trim($city);
        if ($city === '') {
            return null;
        }

        /** @var array{0: float, 1: float, 2?: ?string}|false $hit */
        $hit = $this->cache->remember('municipality:'.mb_strtolower($city).'|'.$department, self::TTL_SECONDS, fn (): array|false => $this->lookup($city, $department) ?? false);

        return $hit === false ? null : new Municipality(GeoPoint::create($hit[0], $hit[1]), $hit[2] ?? null);
    }

    public function suggest(string $query, int $limit = 5): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 3) {
            return [];
        }
        try {
            $features = $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(8)
                ->get(self::ENDPOINT, ['q' => $query, 'limit' => $limit, 'autocomplete' => 1])->throw()->json('features');
        } catch (Throwable) {
            return [];
        }
        $places = [];
        foreach (is_array($features) ? $features : [] as $f) {
            $c = $f['geometry']['coordinates'] ?? null;
            $label = $f['properties']['label'] ?? null;
            if (is_array($c) && count($c) === 2 && is_string($label)) {
                $places[] = ['label' => $label, 'latitude' => (float) $c[1], 'longitude' => (float) $c[0]];
            }
        }

        return $places;
    }

    /** @return array{0: float, 1: float, 2: ?string}|null [lat, lon, official name] */
    private function lookup(string $city, ?string $department): ?array
    {
        try {
            $features = $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(15)
                ->get(self::ENDPOINT, ['q' => $city, 'type' => 'municipality', 'limit' => 5])->throw()->json('features');
        } catch (Throwable) {
            return null;
        }
        foreach (is_array($features) ? $features : [] as $f) {
            $context = (string) ($f['properties']['context'] ?? '');
            $coordinates = $f['geometry']['coordinates'] ?? null;
            if (is_array($coordinates) && count($coordinates) === 2 && ($department === null || str_starts_with($context, $department.','))) {
                $name = $f['properties']['name'] ?? null;

                return [(float) $coordinates[1], (float) $coordinates[0], is_string($name) ? $name : null];
            }
        }

        return null;
    }
}
