<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

/**
 * Name normalisation for matching and search: lower case, accents folded,
 * years and edition ordinals ("12e édition", "2027") dropped.
 */
final class RaceName
{
    public static function normalize(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', "'" => ' ', '’' => ' ', '-' => ' ',
        ]);
        $s = (string) preg_replace('/\b(19|20)\d{2}\b/', ' ', $s);
        $s = (string) preg_replace('/\b\d+\s*(e|eme|ere|er)\s+edition\b/', ' ', $s);
        $s = (string) preg_replace('/[^a-z0-9 ]+/', ' ', $s);
        $s = (string) preg_replace(['/\bst\b/', '/\bste\b/'], ['saint', 'sainte'], $s); // "St Valentin" = "Saint Valentin"

        return trim((string) preg_replace('/\s+/', ' ', $s));
    }

    /** True when every word of the query appears in the name. */
    public static function matches(string $name, string $query): bool
    {
        $haystack = ' '.self::normalize($name).' ';
        foreach (explode(' ', self::normalize($query)) as $word) {
            if ($word !== '' && ! str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }
}
