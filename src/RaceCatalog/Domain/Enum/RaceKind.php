<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Domain\Enum;

enum RaceKind: string
{
    case ROAD = 'ROAD';
    case TRAIL = 'TRAIL';
    case ULTRA = 'ULTRA';
    case CROSS = 'CROSS';

    /** Ultra-trail threshold (ITRA convention): a trail of a marathon or more. */
    public const ULTRA_FROM_METERS = 42000;

    /** The kind a source declares, refined by distance (a long trail is an ultra). */
    public static function forEvent(self $declared, int $distanceMeters): self
    {
        if ($declared === self::TRAIL && $distanceMeters >= self::ULTRA_FROM_METERS) {
            return self::ULTRA;
        }

        return $declared;
    }
}
