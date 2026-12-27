<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Adeorun;

use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;
use Cadence\RaceCatalog\Infrastructure\Source\SyncZones;
use Cadence\Shared\Clock\Clock;
use Illuminate\Http\Client\Factory as Http;

/**
 * Adeorun — registration platform (strong in Île-de-France and the north).
 * One calendar page per region (robots.txt: Allow, no query strings,
 * crawl-delay 10 s, respected). Personal use, credited on the race page —
 * decided by the owner (2026-12-28) despite a generic "no reproduction" clause.
 *
 * @phpstan-import-type AdeorunEvent from AdeorunCalendarParser
 */
final class AdeorunSource implements RaceSource
{
    public const KEY = 'ADEORUN';

    public const CALENDAR = 'https://calendrier.adeorun.com';

    private const CRAWL_DELAY_MS = 10_000;

    private const REGIONS = [
        'ara' => 'auvergne-rhone-alpes', 'bfc' => 'bourgogne-franche-comte', 'bre' => 'bretagne', 'cvl' => 'centre-val-de-loire',
        'cor' => 'corse', 'gde' => 'grand-est', 'hdf' => 'hauts-de-france', 'idf' => 'ile-de-france', 'nor' => 'normandie',
        'naq' => 'nouvelle-aquitaine', 'occ' => 'occitanie', 'pdl' => 'pays-de-la-loire', 'pac' => 'provence-alpes-cote-d-azur',
    ];

    public function __construct(private readonly Http $http, private readonly Clock $clock, private readonly int $pauseMs = self::CRAWL_DELAY_MS)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function listings(array $zones): iterable
    {
        $departments = SyncZones::departmentsOf($zones);
        $now = $this->clock->now()->format('Y-m-d\TH:i');
        foreach ($zones as $i => $zone) {
            $region = self::REGIONS[$zone] ?? null;
            if ($region === null) {
                continue;
            }
            if ($i > 0 && $this->pauseMs > 0) {
                usleep($this->pauseMs * 1000);
            }
            $html = $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(30)->get(self::CALENDAR."/region/{$region}")->throw()->body();
            foreach (AdeorunCalendarParser::parse($html) as $event) {
                if (in_array($event['department'], $departments, true) && RaceText::isRunningRace($event['name'], platformSaysRunning: true)) {
                    yield $this->listing($event, $now);
                }
            }
        }
    }

    /** @param AdeorunEvent $e */
    private function listing(array $e, string $now): RecordListingInput
    {
        $gains = RaceText::elevationGains(implode(' · ', array_column($e['formats'], 'name')), array_column($e['formats'], 'distanceMeters'));

        return new RecordListingInput(
            source: self::KEY,
            externalId: $e['id'],
            name: $e['name'],
            city: $e['city'],
            department: $e['department'],
            latitude: $e['latitude'],
            longitude: $e['longitude'],
            date: $e['date'],
            officialUrl: null,
            registrationUrl: "https://{$e['subdomain']}.adeorun.com/",
            registrationStatus: match (true) {
                $e['closesAt'] !== null && $e['closesAt'] < $now => 'CLOSED',
                $e['opensAt'] !== null && $e['opensAt'] > $now => 'NOT_YET_OPEN',
                ! in_array(false, array_column($e['formats'], 'full'), true) => 'FULL',
                default => 'OPEN',
            },
            events: array_map(static fn (array $f): RaceEventInput => new RaceEventInput(
                $f['name'],
                $f['distanceMeters'],
                $gains[$f['distanceMeters']] ?? null,
                $f['trail'] ? 'TRAIL' : ($f['cross'] ? 'CROSS' : RaceText::kindOf($f['name'].' '.$e['name'])),
                $f['startTime'],
                $f['priceCents'],
            ), $e['formats']),
        );
    }
}
