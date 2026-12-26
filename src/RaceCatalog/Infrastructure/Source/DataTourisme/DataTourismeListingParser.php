<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\DataTourisme;

use Cadence\RaceCatalog\Application\UseCase\RecordListing\RaceEventInput;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingInput;
use Cadence\RaceCatalog\Infrastructure\Source\RaceText;

/**
 * Turns one row of the regional DATAtourisme CSV (tourism offices' open data)
 * into a race listing — or null when the row is not a running race.
 * Tourism listings seldom give distances: they are read from the text when present.
 */
final class DataTourismeListingParser
{
    public const SOURCE = 'DATATOURISME';

    /** Longest span a race (weekend included) may cover. */
    private const MAX_RACE_DAYS = 3;

    private const REGISTRATION_HOSTS = '/(klikego|njuko|protiming|chronostart|sportinnovation|le-sportif|endurancechrono|3wsport|yaka-inscription|helloasso|ikinoa|timepulse|wiclax|chrono-?start)\./i';

    /** @param array<string, string> $row */
    public static function parse(array $row): ?RecordListingInput
    {
        $name = trim($row['Nom_du_POI'] ?? '');
        $text = $name.' '.($row['Description'] ?? '');
        if (! str_contains($row['Categories_de_POI'] ?? '', 'Event')
            || ! RaceText::isRunningRace($name)
            || ! is_numeric($row['Latitude'] ?? '') || ! is_numeric($row['Longitude'] ?? '')) {
            return null;
        }

        $date = self::raceDay($row['Periodes_regroupees'] ?? '');
        if ($date === null) {
            return null;
        }

        [$postcode, $city] = array_pad(explode('#', $row['Code_postal_et_commune'] ?? '', 2), 2, '');
        [$official, $registration] = self::links($row['Contacts_du_POI'] ?? '');
        $kind = RaceText::kindOf($name);
        $distances = RaceText::distances($text);
        $gains = RaceText::elevationGains($text, $distances);

        return new RecordListingInput(
            source: self::SOURCE,
            externalId: trim($row['URI_ID_du_POI'] ?? ''),
            name: $name,
            city: trim($city),
            department: RaceText::departmentOfPostcode(trim($postcode)),
            latitude: (float) $row['Latitude'],
            longitude: (float) $row['Longitude'],
            date: $date,
            officialUrl: $official,
            registrationUrl: $registration,
            registrationStatus: 'UNKNOWN',
            events: array_map(
                static fn (int $m): RaceEventInput => new RaceEventInput('', $m, $gains[$m] ?? null, $kind, null, null),
                $distances,
            ),
        );
    }

    /** First day of the earliest period, unless the event spans more than a race weekend. */
    private static function raceDay(string $periods): ?string
    {
        $best = null;
        foreach (array_filter(explode('|', $periods)) as $period) {
            [$start, $end] = array_pad(explode('<->', $period, 2), 2, '');
            $s = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($start));
            $e = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($end) !== '' ? trim($end) : trim($start));
            if ($s === false || $e === false || $s->diff($e)->days >= self::MAX_RACE_DAYS) {
                continue;
            }
            $best = $best === null ? $s->format('Y-m-d') : min($best, $s->format('Y-m-d'));
        }

        return $best;
    }


    /** @return array{0: ?string, 1: ?string} [official site, registration page] */
    private static function links(string $contacts): array
    {
        preg_match_all('#https?://[^\s<>|\#]+#i', $contacts, $m);
        $official = null;
        $registration = null;
        foreach ($m[0] as $url) {
            if ($registration === null && preg_match(self::REGISTRATION_HOSTS, $url) === 1) {
                $registration = $url;
            } elseif ($official === null && preg_match(self::REGISTRATION_HOSTS, $url) !== 1) {
                $official = $url;
            }
        }

        return [$official, $registration];
    }

}
