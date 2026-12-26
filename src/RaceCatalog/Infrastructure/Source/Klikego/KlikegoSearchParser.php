<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Klikego;

use Cadence\RaceCatalog\Infrastructure\Source\RaceText;

/**
 * Reads the race cards of a Klikego search result page (running, one region):
 * id, link, date, name, town, department and the distances shown as badges.
 */
final class KlikegoSearchParser
{
    /** @return list<array{id: string, url: string, date: string, name: string, city: string, department: string, distances: list<int>}> */
    public static function parse(string $html): array
    {
        $cards = preg_split('/(?=<div class="relative w-full md:max-w-64)/', $html) ?: [];
        $races = [];
        foreach ($cards as $card) {
            if (preg_match('#href="(https://www\.klikego\.com/inscription/[^"?]+)#', $card, $url) !== 1
                || preg_match('/data-id="([0-9]+)(?:-\d+)?"/', $card, $id) !== 1) {
                continue;
            }
            $texts = array_values(array_filter(array_map(
                static fn (string $t): string => trim(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{202F}\u{00A0}"),
                preg_split('/<[^>]+>/', $card) ?: [],
            ), static fn (string $t): bool => $t !== ''));

            $date = null;
            $at = 0;
            foreach ($texts as $i => $t) {
                if (($date = RaceText::frenchDate($t)) !== null) {
                    $at = $i;
                    break;
                }
            }
            $name = $texts[$at + 1] ?? '';
            $place = $texts[$at + 2] ?? '';
            if ($date === null || $name === '' || preg_match('/^(.*),\s*.*\((\w{2,3})\)$/u', $place, $p) !== 1) {
                continue;
            }
            $badges = implode(' ', array_slice($texts, $at + 3));

            $races[] = [
                'id' => $id[1],
                'url' => $url[1],
                'date' => $date,
                'name' => $name,
                'city' => trim($p[1]),
                'department' => $p[2],
                'distances' => RaceText::distances($badges.' '.$name),
            ];
        }

        return $races;
    }
}
