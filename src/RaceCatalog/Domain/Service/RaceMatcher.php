<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Service;

use Cadence\RaceCatalog\Domain\Model\Race;
use Cadence\RaceCatalog\Domain\ValueObject\GeoPoint;

/**
 * Decides whether a listing from a new source is a race we already know:
 * same normalised name (or one containing the other) and close enough.
 */
final class RaceMatcher
{
    public const SAME_PLACE_METERS = 15_000;

    /** @param list<Race> $candidates */
    public static function findIn(array $candidates, string $name, GeoPoint $location): ?Race
    {
        $wanted = RaceName::normalize($name);
        if ($wanted === '') {
            return null;
        }
        foreach ($candidates as $race) {
            $known = RaceName::normalize($race->name());
            $sameName = $known === $wanted || str_contains($known, $wanted) || str_contains($wanted, $known);
            if ($sameName && $race->location()->metersTo($location) <= self::SAME_PLACE_METERS) {
                return $race;
            }
        }

        return null;
    }
}
