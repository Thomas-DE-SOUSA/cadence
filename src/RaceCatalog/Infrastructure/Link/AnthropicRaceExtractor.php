<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Link;

use Cadence\RaceCatalog\Application\Port\ExtractedRace;
use Cadence\RaceCatalog\Application\Port\RaceExtractor;
use Cadence\RaceCatalog\Domain\Enum\RaceKind;
use Cadence\Shared\Infrastructure\Ai\AnthropicClient;

/** Claude (Haiku) reads the race out of the page text, as strict JSON. */
final class AnthropicRaceExtractor implements RaceExtractor
{
    private const SYSTEM = <<<'TXT'
        You extract one running race (road race, trail, cross) from the text of a French web page.
        Rules:
        - Only facts written on the page. Never invent. If the page is not about a running race with a date, set found=false.
        - date: the next edition's date (YYYY-MM-DD). A date without a year is the next one on or after today. If several days, the first day.
        - city: the start town only, no postcode. department: French department code (e.g. "56", "2A") from the postcode or the page, else "".
        - events: every running distance of this edition (skip walks/randonnées, kids races, relays). distance_km as a number; elevation_gain_m = D+ in metres, 0 when not written; price_euros 0 when not written.
        - kind: TRAIL for trails, ULTRA for trails of 80 km or more, CROSS for cross-country, else ROAD.
        - name: the race's name, without year or edition number.
        - official_url / registration_url: absolute links written on the page, else "".
        - confidence: HIGH when date, place and distances are all clear; MEDIUM when one is guessed; LOW otherwise.
        TXT;

    public function __construct(private readonly AnthropicClient $client)
    {
    }

    public function extract(string $url, string $pageText, string $today): ?ExtractedRace
    {
        $json = $this->client->completeJson(self::SYSTEM, "Today: {$today}\nPage: {$url}\n\n<page>\n{$pageText}\n</page>", self::schema(), 2048);
        /** @var array{found?: bool, name?: string, date?: string, city?: string, department?: string, official_url?: string, registration_url?: string, confidence?: string, events?: list<array{name?: string, distance_km?: float|int, elevation_gain_m?: int, kind?: string, price_euros?: float|int}>}|null $r */
        $r = json_decode($json, true);
        if (! is_array($r) || ($r['found'] ?? false) !== true || trim($r['name'] ?? '') === '' || trim($r['city'] ?? '') === '') {
            return null;
        }
        $kinds = array_map(static fn (RaceKind $k): string => $k->value, RaceKind::cases());

        return new ExtractedRace(
            trim((string) $r['name']),
            (string) ($r['date'] ?? ''),
            trim((string) $r['city']),
            ($r['department'] ?? '') === '' ? null : (string) $r['department'],
            self::link($r['official_url'] ?? ''),
            self::link($r['registration_url'] ?? ''),
            array_map(static fn (array $e): array => [
                'name' => trim((string) ($e['name'] ?? '')),
                'distanceMeters' => (int) round((float) ($e['distance_km'] ?? 0) * 1000),
                'elevationGainMeters' => ($e['elevation_gain_m'] ?? 0) > 0 ? (int) $e['elevation_gain_m'] : null,
                'kind' => in_array($e['kind'] ?? '', $kinds, true) ? (string) $e['kind'] : 'ROAD',
                'priceCents' => ($e['price_euros'] ?? 0) > 0 ? (int) round((float) $e['price_euros'] * 100) : null,
            ], $r['events'] ?? []),
            in_array($r['confidence'] ?? '', ExtractedRace::CONFIDENCES, true) ? (string) $r['confidence'] : 'LOW',
        );
    }

    private static function link(string $url): ?string
    {
        return preg_match('#^https?://\S+$#i', trim($url)) === 1 ? trim($url) : null;
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $string = ['type' => 'string'];
        $number = ['type' => 'number'];

        return [
            'type' => 'object',
            'properties' => [
                'found' => ['type' => 'boolean'],
                'name' => $string,
                'date' => $string,
                'city' => $string,
                'department' => $string,
                'official_url' => $string,
                'registration_url' => $string,
                'confidence' => ['type' => 'string', 'enum' => ExtractedRace::CONFIDENCES],
                'events' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => $string,
                        'distance_km' => $number,
                        'elevation_gain_m' => ['type' => 'integer'],
                        'kind' => ['type' => 'string', 'enum' => ['ROAD', 'TRAIL', 'ULTRA', 'CROSS']],
                        'price_euros' => $number,
                    ],
                    'required' => ['name', 'distance_km', 'elevation_gain_m', 'kind', 'price_euros'],
                    'additionalProperties' => false,
                ]],
            ],
            'required' => ['found', 'name', 'date', 'city', 'department', 'official_url', 'registration_url', 'confidence', 'events'],
            'additionalProperties' => false,
        ];
    }
}
