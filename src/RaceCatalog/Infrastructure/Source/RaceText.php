<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source;

/**
 * Reading races out of free French text, shared by every source adapter:
 * is it a running race, what kind, which distances, which department.
 */
final class RaceText
{
    private const RUNNING = '/\b(trail|ultra[- ]?(trail|tour|marin)|course(s)? (à|a) pied|course(s)? nature|courses?|semi[- ]?marathon|marathon|foul[ée]es?|corrida|cross|run|running|ekiden|\d+ ?km)\b/iu';

    /** Never a running race, whatever else the name says. */
    private const NEVER = '/\b(vtt|v[ée]lo|cyclo\w*|nage|natation|kayak|cano[ëe]|[ée]questre|moto|auto|voile|r[ée]gate|sortie|initiation|stage|entra[iî]nement|atelier|s[ée]ance|concert|exposition|conf[ée]rence|portes?|tri(athlon)?|duathlon|aquathlon|swimrun|biathlon|plantes?|hippiques?|chevaux|caisses?|karting)\b/iu';

    /** Walking / orienteering: only a race if a running word is there too ("Trail et marche nordique"). */
    private const WALKING = '/\b(marche|nordique|randonn[ée]es?|rando|orientation)\b/iu';

    private const RUNNING_WORD = '/\b(trail|course|courses|run|running|foul[ée]es?|corrida|cross|semi|marathon)\b/iu';

    /** Kids' races and the like are not race events for an adult athlete. */
    private const MIN_EVENT_METERS = 2000;

    private const MAX_EVENT_METERS = 250_000;

    /** @param bool $platformSaysRunning the source already files it under running/trail */
    public static function isRunningRace(string $name, bool $platformSaysRunning = false): bool
    {
        if (preg_match(self::NEVER, $name) === 1) {
            return false;
        }
        if (preg_match(self::WALKING, $name) === 1 && preg_match(self::RUNNING_WORD, $name) !== 1) {
            return false;
        }

        return $platformSaysRunning || preg_match(self::RUNNING, $name) === 1;
    }

    public static function isWalkingOnly(string $label): bool
    {
        return preg_match(self::WALKING, $label) === 1 && preg_match(self::RUNNING_WORD, $label) !== 1;
    }

    /** ROAD | TRAIL | CROSS, from the race name. */
    public static function kindOf(string $name): string
    {
        if (preg_match('/\b(trail|ultra[- ]?(trail|tour|marin)|course(s)? nature)\b/iu', $name) === 1) {
            return 'TRAIL';
        }

        return preg_match('/\bcross\b/iu', $name) === 1 ? 'CROSS' : 'ROAD';
    }

    /** @return list<int> distances in metres found in the text, ascending, without near-duplicates */
    public static function distances(string $text): array
    {
        // Walking / hiking / bike distances are not race events.
        $sentences = preg_split('/(?<=[.;!?])\s+|\n+/u', $text) ?: [];
        $text = implode(' ', array_filter($sentences, static fn (string $s): bool => preg_match('/\b(marche|randonn\w*|rando|vtt|v[ée]lo)\b/iu', $s) !== 1));

        $found = [];
        if (preg_match_all('/(\d{1,3}(?:[.,]\d{1,3})?)\s?km\b/iu', $text, $m) > 0) {
            foreach ($m[1] as $km) {
                $found[] = (int) round((float) str_replace(',', '.', $km) * 1000);
            }
        }
        if (preg_match('/\bsemi[- ]?marathon\b/iu', $text) === 1) {
            $found[] = 21097;
        }
        if (preg_match('/(?<!semi[- ])(?<!semi)\bmarathon\b/iu', $text) === 1) {
            $found[] = 42195;
        }

        return self::distinct(array_filter($found, static fn (int $m): bool => $m >= self::MIN_EVENT_METERS && $m <= self::MAX_EVENT_METERS));
    }

    /** "29000" → "29", "20000" → "2A", "97400" → "974". */
    public static function departmentOfPostcode(string $postcode): ?string
    {
        if (preg_match('/^\d{5}$/', $postcode) !== 1) {
            return null;
        }
        if (str_starts_with($postcode, '97') || str_starts_with($postcode, '98')) {
            return substr($postcode, 0, 3);
        }
        if (str_starts_with($postcode, '20')) {
            return (int) $postcode < 20200 ? '2A' : '2B';
        }

        return substr($postcode, 0, 2);
    }

    /** "27 déc. 2026" / "20–21 mars 2027" → "2026-12-27" / "2027-03-20". */
    public static function frenchDate(string $text): ?string
    {
        if (preg_match('/(\d{1,2})(?:\s*[–-]\s*\d{1,2})?\s+([a-zéû]+)\.?\s+(\d{4})/iu', $text, $m) !== 1) {
            return null;
        }
        $month = self::monthNumber($m[2]);

        return $month === null || ! checkdate($month, (int) $m[1], (int) $m[3]) ? null : sprintf('%04d-%02d-%02d', (int) $m[3], $month, (int) $m[1]);
    }

    /** "janv", "févr.", "déc" → 1, 2, 12. */
    public static function monthNumber(string $abbreviation): ?int
    {
        $months = ['janv' => 1, 'jan' => 1, 'févr' => 2, 'fevr' => 2, 'fév' => 2, 'mars' => 3, 'avr' => 4, 'mai' => 5, 'juin' => 6, 'juil' => 7, 'août' => 8, 'aout' => 8, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'déc' => 12, 'dec' => 12];

        return $months[rtrim(mb_strtolower(trim($abbreviation)), '.')] ?? null;
    }

    /**
     * @param array<int> $meters
     *
     * @return list<int>
     */
    private static function distinct(array $meters): array
    {
        sort($meters);
        $unique = [];
        foreach ($meters as $d) {
            if ($unique === [] || $d - $unique[count($unique) - 1] > $d * 0.03) {
                $unique[] = $d;
            }
        }

        return $unique;
    }
}
