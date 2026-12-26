<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Protiming;

use Cadence\RaceCatalog\Infrastructure\Source\RaceText;

/**
 * Reads one page of the Protiming upcoming-events list: id, path, first day,
 * last day (multi-day challenges), name, town, department, type and the
 * registration status shown.
 */
final class ProtimingListParser
{
    /** @return list<array{id: string, path: string, date: string, endDate: string, name: string, city: string, department: string, type: string, status: string}> */
    public static function parse(string $html): array
    {
        preg_match_all('#<li class="border-grey-200 border-b.*?</li>#s', $html, $rows);
        $events = [];
        foreach ($rows[0] as $row) {
            if (preg_match('#href="(/events/(\d+)-[^"]+)"#', $row, $link) !== 1) {
                continue;
            }
            preg_match_all('/dateTime="(\d{4}-\d{2}-\d{2})"/', $row, $days);
            $texts = array_values(array_filter(array_map(
                static fn (string $t): string => trim(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                preg_split('/<[^>]+>/', $row) ?: [],
            ), static fn (string $t): bool => $t !== ''));
            $joined = implode('|', $texts);
            if ($days[1] === []
                || preg_match('/font-heading block[^>]*>([^<]+)</', $row, $name) !== 1
                || preg_match('/\|([^|]+)\|\(\|(\w{2,3})\|\)\|([^|]+)\|([^|]+)/u', $joined, $place) !== 1) {
                continue;
            }

            $events[] = [
                'id' => $link[2],
                'path' => $link[1],
                'date' => $days[1][0],
                'endDate' => self::endDate($days[1][0], $texts, trim(html_entity_decode($name[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                'name' => trim(html_entity_decode($name[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'city' => trim($place[1]),
                'department' => $place[2],
                'type' => trim($place[3]),
                'status' => trim($place[4]),
            ];
        }

        return $events;
    }

    /**
     * A multi-day row shows "15 | nov | 28 | déc" before the name; a one-day row one day/month pair.
     *
     * @param list<string> $texts
     */
    private static function endDate(string $start, array $texts, string $name): string
    {
        $before = array_slice($texts, 0, max(0, (int) array_search($name, $texts, true)));
        $pairs = [];
        for ($i = 0; $i + 1 < count($before); $i++) {
            if (ctype_digit($before[$i]) && ($month = RaceText::monthNumber($before[$i + 1])) !== null) {
                $pairs[] = [(int) $before[$i], $month];
            }
        }
        if (count($pairs) < 2) {
            return $start;
        }
        [$day, $month] = $pairs[count($pairs) - 1];
        $year = (int) substr($start, 0, 4) + ($month < (int) substr($start, 5, 2) ? 1 : 0);

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
