<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

/**
 * Town names as sources write them ("St brieuc", "L etang la ville", "paris")
 * against the official name of the municipality ("Saint-Brieuc"). The
 * official name is taken only when it is clearly the same town.
 */
final class CityName
{
    /** Spelling slips tolerated between the two names ("sur seich" / "sur Seiche"). */
    private const MAX_TYPOS = 2;

    /** The name to show: the official one when it is the same town, else the source's, tidied. */
    public static function preferred(string $fromSource, ?string $official): string
    {
        $fromSource = trim((string) preg_replace('/\s+/u', ' ', $fromSource));
        if ($official !== null && trim($official) !== '' && self::sameTown($fromSource, $official)) {
            return trim($official);
        }

        return $fromSource === mb_strtolower($fromSource) || $fromSource === mb_strtoupper($fromSource)
            ? mb_convert_case($fromSource, MB_CASE_TITLE)
            : $fromSource;
    }

    public static function sameTown(string $a, string $b): bool
    {
        $a = self::key($a);
        $b = self::key($b);
        if ($a === '' || $b === '') {
            return false;
        }

        return $a === $b || (min(strlen($a), strlen($b)) >= 8 && levenshtein($a, $b) <= self::MAX_TYPOS);
    }

    /** "St-Méen-le-Grand" → "saint meen le grand"; "13ème" → "13". */
    private static function key(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', 'ÿ' => 'y']);
        $s = (string) preg_replace("/[-'’_.,]/u", ' ', $s);
        $s = (string) preg_replace('/\b(\d+)\s*(?:eme|e|er|ere)\b/u', '$1', $s);
        $s = (string) preg_replace(['/\bste\b/u', '/\bst\b/u'], ['sainte', 'saint'], $s);

        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
