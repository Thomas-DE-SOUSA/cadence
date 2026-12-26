<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Klikego;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;
use Cadence\RaceCatalog\Infrastructure\Source\SyncZones;
use Illuminate\Http\Client\Factory as Http;

/**
 * Klikego — registration platform, strong in Brittany. One search request per
 * zone returns every upcoming running event there (robots.txt allows /v8/ and
 * /inscription/; only the public listing is read).
 */
final class KlikegoSource implements RaceSource
{
    public const KEY = 'KLIKEGO';

    public const SEARCH = 'https://www.klikego.com/v8/evenements/search.jsp';

    public function __construct(private readonly Http $http, private readonly Geocoder $geocoder)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function listings(array $zones): iterable
    {
        foreach ($zones as $zone) {
            $html = $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(60)
                ->get(self::SEARCH, ['sport' => 'running', 'geo' => implode(';', SyncZones::departments($zone)).';'])
                ->throw()->body();

            foreach (KlikegoSearchParser::parse($html) as $race) {
                if (! RaceText::isRunningRace($race['name'], platformSaysRunning: true)) {
                    continue;
                }
                $at = $this->geocoder->municipality($race['city'], $race['department']);
                if ($at === null) {
                    continue;
                }
                $kind = RaceText::kindOf($race['name']);

                yield new RecordListingInput(
                    source: self::KEY,
                    externalId: $race['id'],
                    name: $race['name'],
                    city: $race['city'],
                    department: $race['department'],
                    latitude: $at->latitude,
                    longitude: $at->longitude,
                    date: $race['date'],
                    officialUrl: null,
                    registrationUrl: $race['url'],
                    registrationStatus: 'UNKNOWN',
                    events: array_map(static fn (int $m): RaceEventInput => new RaceEventInput('', $m, null, $kind, null, null), $race['distances']),
                );
            }
        }
    }
}
