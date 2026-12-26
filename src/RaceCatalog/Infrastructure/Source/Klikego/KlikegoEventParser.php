<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source\Klikego;

/** Reads the organiser's description on a Klikego event page (/inscription/…, allowed by robots.txt). */
final class KlikegoEventParser
{
    /** Plain text of the description blocks, up to the "Cartes" section. */
    public static function description(string $html): string
    {
        $start = strpos($html, 'class="prose');
        if ($start === false) {
            return '';
        }
        $end = strpos($html, 'Cartes', $start);
        $block = substr($html, $start, $end === false ? 20_000 : $end - $start);
        $block = (string) preg_replace('#<(br|/p|/li|/div)[^>]*>#i', "\n", '<div '.$block);
        $text = html_entity_decode(strip_tags($block), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text));
    }
}
