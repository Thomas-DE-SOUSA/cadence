<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Protiming;

use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\RaceSource;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Domain\Service\CityName;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;
use Cadence\RaceCatalog\Infrastructure\Source\SyncZones;
use Illuminate\Http\Client\Factory as Http;

/**
 * Protiming — registration and timing platform, strong in Île-de-France.
 * Walks the national running and trail lists (robots.txt: Allow /, content
 * signal search=yes), keeps the zones' departments, then reads each kept
 * event's page for its events, prices and availability. Paced politely.
 */
final class ProtimingSource implements RaceSource
{
    public const KEY = 'PROTIMING';

    public const BASE = 'https://www.protiming.fr';

    private const TYPES = ['running', 'trail'];

    private const MAX_PAGES = 40;

    private const MAX_RACE_DAYS = 3;

    public function __construct(private readonly Http $http, private readonly Geocoder $geocoder, private readonly int $pauseMs = 1000)
    {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function listings(array $zones): iterable
    {
        $departments = SyncZones::departmentsOf($zones);
        $seen = [];
        foreach (self::TYPES as $type) {
            for ($page = 1; $page <= self::MAX_PAGES; $page++) {
                $rows = ProtimingListParser::parse($this->get('/events', ['type' => $type, 'page' => $page]));
                $fresh = array_filter($rows, static fn (array $r): bool => ! isset($seen[$r['id']]));
                if ($fresh === []) {
                    break;
                }
                foreach ($fresh as $row) {
                    $seen[$row['id']] = true;
                    $days = (int) (new \DateTimeImmutable($row['date']))->diff(new \DateTimeImmutable($row['endDate']))->days;
                    if (! in_array($row['department'], $departments, true) || $days >= self::MAX_RACE_DAYS || ! RaceText::isRunningRace($row['name'], platformSaysRunning: true)) {
                        continue;
                    }
                    $listing = $this->listing($row);
                    if ($listing !== null) {
                        yield $listing;
                    }
                }
            }
        }
    }

    /** @param array{id: string, path: string, date: string, endDate: string, name: string, city: string, department: string, type: string, status: string} $row */
    private function listing(array $row): ?RecordListingInput
    {
        $town = $this->geocoder->municipality($row['city'], $row['department']);
        if ($town === null) {
            return null;
        }
        $events = ProtimingEventParser::events($this->get($row['path']));
        $kind = strcasecmp($row['type'], 'Trail') === 0 ? 'TRAIL' : RaceText::kindOf($row['name']);
        $gains = RaceText::elevationGains(implode(' · ', array_column($events, 'name')), array_column($events, 'distanceMeters'));

        return new RecordListingInput(
            source: self::KEY,
            externalId: $row['id'],
            name: $row['name'],
            city: CityName::preferred($row['city'], $town->officialName),
            department: $row['department'],
            latitude: $town->location->latitude,
            longitude: $town->location->longitude,
            date: $row['date'],
            officialUrl: null,
            registrationUrl: self::BASE.$row['path'],
            registrationStatus: self::status($row['status'], $events),
            events: array_map(static fn (array $e): RaceEventInput => new RaceEventInput($e['name'], $e['distanceMeters'], $gains[$e['distanceMeters']] ?? null, $kind, null, $e['priceCents']), $events),
        );
    }

    /** @param list<array{available: bool}> $events */
    private static function status(string $shown, array $events): string
    {
        $shown = mb_strtolower($shown);

        return match (true) {
            str_contains($shown, 'clôtur') => 'CLOSED',
            str_contains($shown, 'complet') => 'FULL',
            str_contains($shown, 'ouvert') => 'OPEN',
            $events !== [] && ! in_array(true, array_column($events, 'available'), true) => 'FULL',
            default => 'UNKNOWN',
        };
    }

    /** @param array<string, scalar> $query */
    private function get(string $path, array $query = []): string
    {
        if ($this->pauseMs > 0) {
            usleep($this->pauseMs * 1000);
        }

        return $this->http->withUserAgent('Cadence-Trailfinder/1.0 (personal race catalogue)')->timeout(30)->get(self::BASE.$path, $query)->throw()->body();
    }
}
