<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Adeorun;

/**
 * Reads an Adeorun calendar page (calendrier.adeorun.com/region/…): the page
 * embeds its data as JSON (__NEXT_DATA__) — upcoming events with place,
 * registration dates and formats. Keeps running formats only (trail, urban
 * trail, road, cross), 3 km and more.
 *
 * @phpstan-type AdeorunFormat array{name: string, distanceMeters: int, trail: bool, cross: bool, startTime: ?string, priceCents: ?int, full: bool}
 * @phpstan-type AdeorunEvent array{id: string, subdomain: string, name: string, date: string, city: string, department: string, latitude: float, longitude: float, opensAt: ?string, closesAt: ?string, formats: list<AdeorunFormat>}
 */
final class AdeorunCalendarParser
{
    private const RUNNING = ['trail' => 'TRAIL', 'urban-trail' => 'TRAIL', 'course-a-pied' => 'ROAD', 'cross' => 'CROSS'];

    private const MIN_METERS = 3000;

    /** @return list<AdeorunEvent> */
    public static function parse(string $html): array
    {
        if (preg_match('#<script id="__NEXT_DATA__" type="application/json">(.*?)</script>#s', $html, $m) !== 1) {
            return [];
        }
        $props = json_decode($m[1], true)['props']['pageProps'] ?? null;
        if (! is_array($props)) {
            return [];
        }
        $kinds = [];
        foreach ($props['catalogue']['disciplines'] ?? [] as $d) {
            if (isset($d['id'], $d['slug'], self::RUNNING[$d['slug']])) {
                $kinds[(string) $d['id']] = self::RUNNING[$d['slug']];
            }
        }
        $events = [];
        foreach (self::eventsIn($props) as $e) {
            $place = $e['place'] ?? [];
            if (! isset($e['id'], $e['subdomain'], $e['name'], $e['startDate'], $place['lat'], $place['lng'], $place['communeName'])) {
                continue;
            }
            $formats = [];
            foreach ($e['formats'] ?? [] as $f) {
                $kind = $kinds[(string) ($f['disciplineId'] ?? '')] ?? null;
                $meters = isset($f['distanceKm']) && is_numeric($f['distanceKm']) ? (int) round((float) $f['distanceKm'] * 1000) : 0;
                if ($kind === null || $meters < self::MIN_METERS) {
                    continue;
                }
                $price = $f['price'] ?? null;
                $formats[] = [
                    'name' => trim((string) ($f['label'] ?? '')),
                    'distanceMeters' => $meters,
                    'trail' => $kind === 'TRAIL',
                    'cross' => $kind === 'CROSS',
                    'startTime' => isset($f['time']) && preg_match('/^\d{2}:\d{2}$/', (string) $f['time']) === 1 ? (string) $f['time'] : null,
                    'priceCents' => is_array($price) && isset($price['baseCents']) ? (int) $price['baseCents'] + (int) ($price['feesCents'] ?? 0) : null,
                    'full' => in_array($f['state'] ?? null, ['full', 'waitlist'], true),
                ];
            }
            if ($formats === []) {
                continue;
            }
            $events[] = [
                'id' => (string) $e['id'],
                'subdomain' => (string) $e['subdomain'],
                'name' => html_entity_decode(trim((string) $e['name']), ENT_QUOTES),
                'date' => substr((string) $e['startDate'], 0, 10),
                'city' => (string) $place['communeName'],
                'department' => (string) ($place['department'] ?? ''),
                'latitude' => (float) $place['lat'],
                'longitude' => (float) $place['lng'],
                'opensAt' => isset($e['registration']['opensAt']) ? (string) $e['registration']['opensAt'] : null,
                'closesAt' => isset($e['registration']['closesAt']) ? (string) $e['registration']['closesAt'] : null,
                'formats' => $formats,
            ];
        }

        return $events;
    }

    /**
     * The page's event list, wherever the page template put it.
     *
     * @param array<mixed> $node
     *
     * @return list<array<string, mixed>>
     */
    private static function eventsIn(array $node): array
    {
        if (isset($node['events']) && is_array($node['events']) && array_is_list($node['events'])) {
            return $node['events'];
        }
        foreach ($node as $child) {
            if (is_array($child) && ($found = self::eventsIn($child)) !== []) {
                return $found;
            }
        }

        return [];
    }
}
