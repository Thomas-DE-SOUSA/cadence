<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Protiming;

use Cadence\RaceCatalog\Infrastructure\Source\RaceText;

/**
 * Reads the schema.org SportsEvent of a Protiming event page: one Offer per
 * event ("10km COURSE", price, availability). Walking events are left out.
 */
final class ProtimingEventParser
{
    /** @return list<array{name: string, distanceMeters: int, priceCents: ?int, available: bool}> */
    public static function events(string $html): array
    {
        $event = self::sportsEvent($html);
        $offers = is_array($event['offers'] ?? null) ? $event['offers'] : [];
        $events = [];
        foreach ($offers as $offer) {
            $name = is_array($offer) && is_string($offer['name'] ?? null) ? trim($offer['name']) : '';
            $distance = RaceText::distances($name)[0] ?? null;
            if ($name === '' || $distance === null || RaceText::isWalkingOnly($name)) {
                continue;
            }
            $price = is_numeric($offer['price'] ?? null) ? (int) round((float) $offer['price'] * 100) : null;
            $events[] = [
                'name' => $name,
                'distanceMeters' => $distance,
                'priceCents' => $price,
                'available' => str_ends_with((string) ($offer['availability'] ?? ''), 'InStock'),
            ];
        }

        return $events;
    }

    /** @return array<string, mixed> */
    private static function sportsEvent(string $html): array
    {
        preg_match_all('#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#s', $html, $scripts);
        foreach ($scripts[1] as $json) {
            $data = json_decode($json, true);
            if (is_array($data) && ($data['@type'] ?? null) === 'SportsEvent') {
                return $data;
            }
        }

        return [];
    }
}
