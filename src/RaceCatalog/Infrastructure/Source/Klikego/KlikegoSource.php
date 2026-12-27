<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Klikego;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Domain\Service\CityName;
use Cadence\RaceCatalog\Infrastructure\Source\AiElevationGains;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;
use Cadence\RaceCatalog\Infrastructure\Source\SyncZones;
use Illuminate\Http\Client\Factory as Http;

/**
 * Klikego — registration platform, strong in Brittany. One search request per
 * zone returns every upcoming running event there; each event page is then read
 * for the D+ of its events (robots.txt allows /v8/ and /inscription/; its
 * /documents/ — where the GPX files are — is disallowed and never fetched).
 */
final class KlikegoSource implements RaceSource
{
    public const KEY = 'KLIKEGO';

    public const SEARCH = 'https://www.klikego.com/v8/evenements/search.jsp';

    private const USER_AGENT = 'Cadence-Trailfinder/1.0 (personal race catalogue)';

    public function __construct(private readonly Http $http, private readonly Geocoder $geocoder, private readonly AiElevationGains $ai, private readonly int $pauseMs = 1000)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function listings(array $zones): iterable
    {
        foreach ($zones as $zone) {
            $html = $this->http->withUserAgent(self::USER_AGENT)->timeout(60)
                ->get(self::SEARCH, ['sport' => 'running', 'geo' => implode(';', SyncZones::departments($zone)).';'])
                ->throw()->body();

            foreach (KlikegoSearchParser::parse($html) as $race) {
                if (! RaceText::isRunningRace($race['name'], platformSaysRunning: true)) {
                    continue;
                }
                $town = $this->geocoder->municipality($race['city'], $race['department']);
                if ($town === null) {
                    continue;
                }
                $kind = RaceText::kindOf($race['name']);
                $description = $race['distances'] === [] ? '' : $this->description($race['url']);
                $gains = $description === '' ? [] : $this->ai->completed($description, $race['distances'], RaceText::elevationGains($description, $race['distances']));

                yield new RecordListingInput(
                    source: self::KEY,
                    externalId: $race['id'],
                    name: $race['name'],
                    city: CityName::preferred($race['city'], $town->officialName),
                    department: $race['department'],
                    latitude: $town->location->latitude,
                    longitude: $town->location->longitude,
                    date: $race['date'],
                    officialUrl: null,
                    registrationUrl: $race['url'],
                    registrationStatus: 'UNKNOWN',
                    events: array_map(static fn (int $m): RaceEventInput => new RaceEventInput('', $m, $gains[$m] ?? null, $kind, null, null), $race['distances']),
                );
            }
        }
    }

    /** The organiser's text on the event page; empty when the page cannot be read (the race is still listed). */
    private function description(string $url): string
    {
        usleep($this->pauseMs * 1000);
        try {
            return KlikegoEventParser::description($this->http->withUserAgent(self::USER_AGENT)->timeout(30)->get($url)->throw()->body());
        } catch (\Throwable) {
            return '';
        }
    }
}
